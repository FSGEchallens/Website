<?php

namespace App\Console\Commands;

use App\Models\Cours;
use App\Models\Groupe;
use App\Models\Inscription;
use App\Models\Participant;
use App\Models\Payeur;
use App\Services\Journal;
use App\Support\LecteurTableur;
use App\Support\NumeroMobile;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Importe les inscriptions de l'ancien site depuis l'export Excel (une ligne par inscription).
 *
 * - Payeur : l'« adulte » de la ligne (lui-même ou représentant légal), regroupé par e-mail + prénom + nom.
 * - Participant : l'enfant si « Prénom enfant » est rempli, sinon l'adulte lui-même ; le n° AVS (colonne no_avs)
 *   est le sien, remis au format 756.xxxx.xxxx.xx puis chiffré.
 * - Inscription : cours retrouvé d'après le libellé de l'ancien site (« Enfantine - Mardi 2 (Echallens) » =
 *   2e cours du mardi du groupe Enfantine) ; libellé gardé dans `cours_origine` ; statut converti.
 *
 * Données personnelles d'enfants : le fichier n'est JAMAIS mis dans Git. Il est déposé sur le serveur dans
 * storage/app/private/import/ et supprimé après l'import (sauf --garder). À lancer sur le serveur uniquement.
 * Sans doublon : une inscription déjà importée (même participant, même cours d'origine, même date) est ignorée.
 */
#[Signature('inscriptions:importer {fichier=import/inscriptions.xlsx : Fichier dans storage/app/private} {--garder : Ne pas supprimer le fichier après l\'import}')]
#[Description('Importe les inscriptions de l\'ancien site depuis l\'export Excel')]
class ImporterInscriptions extends Command
{
    /** Statuts de l'ancien site => [statut, à facturer]. */
    private const STATUTS = [
        'en attente' => ['en_attente', false],
        'nouveau' => ['nouvelle', false],
        'essais' => ['essai', false],
        'essai' => ['essai', false],
        'inscrit' => ['inscrit', false],
        'inscrit (a facturer)' => ['inscrit', true],
        'en arret' => ['en_arret', false],
        'demission' => ['demission', false],
        'annulation' => ['annule', false],
    ];

    private const JOURS = ['lundi' => 1, 'mardi' => 2, 'mercredi' => 3, 'jeudi' => 4, 'vendredi' => 5, 'samedi' => 6, 'dimanche' => 7];

    /** @var array<string, Payeur> */
    private array $payeurs = [];

    /** @var array<string, Participant> */
    private array $participants = [];

    /** @var array<string, ?int> libellé de l'ancien site => identifiant du cours */
    private array $coursTrouves = [];

    /** @var Collection<int, Groupe> */
    private Collection $groupes;

    public function handle(): int
    {
        $disque = Storage::disk('local');
        $fichier = ltrim((string) $this->argument('fichier'), '/');

        if (! $disque->exists($fichier)) {
            $this->error('Fichier introuvable : storage/app/private/'.$fichier);

            return self::FAILURE;
        }

        try {
            $lignes = LecteurTableur::lire($disque->path($fichier));
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->groupes = Groupe::with(['cours.sessions'])->get();
        $compteurs = ['importees' => 0, 'deja' => 0, 'sans_cours' => 0, 'avs_invalides' => 0, 'ignorees' => 0];

        Journal::avecNote('Import des inscriptions de l\'ancien site', function () use ($lignes, &$compteurs): void {
            foreach ($lignes as $numero => $ligne) {
                try {
                    // Fonction classique (et non « fn ») : les compteurs doivent être modifiés par référence.
                    DB::transaction(function () use ($ligne, &$compteurs): void {
                        $this->importerLigne($ligne, $compteurs);
                    });
                } catch (Throwable $exception) {
                    $compteurs['ignorees']++;
                    $this->warn('Ligne '.($numero + 2).' ignorée : '.$exception->getMessage());
                }
            }
        });

        $this->newLine();
        $this->info($compteurs['importees'].' inscription(s) importée(s) sur '.count($lignes).' ligne(s).');
        $this->line($compteurs['deja'].' déjà présente(s), '.$compteurs['ignorees'].' ligne(s) ignorée(s).');
        $this->line(count($this->payeurs).' payeur(s) et '.count($this->participants).' participant(s) concernés.');

        if ($compteurs['avs_invalides'] > 0) {
            $this->warn($compteurs['avs_invalides'].' n° AVS non reconnu(s) : laissés vides, à compléter.');
        }

        $sansCours = array_keys(array_filter($this->coursTrouves, fn ($id) => $id === null));

        if ($sansCours !== []) {
            $this->warn($compteurs['sans_cours'].' inscription(s) dont le cours n\'a pas été retrouvé (libellé gardé, cours à choisir dans la gestion) :');

            foreach ($sansCours as $libelle) {
                $this->line(' - '.$libelle);
            }
        }

        if (! $this->option('garder')) {
            $disque->delete($fichier);
            $this->line('Le fichier a été supprimé du serveur (données personnelles).');
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $ligne
     * @param  array<string, int>  $compteurs
     */
    private function importerLigne(array $ligne, array &$compteurs): void
    {
        $v = fn (string $colonne) => trim((string) ($ligne[$colonne] ?? ''));

        if ($v('Prénom adulte') === '' && $v('Nom adulte') === '') {
            throw new \RuntimeException('pas de nom d\'adulte');
        }

        $payeur = $this->payeur($v);
        $enfant = $v('Prénom enfant') !== '' || $v('Nom enfant') !== '';
        $avs = $this->avs($v('no_avs'));

        if ($v('no_avs') !== '' && $avs === null) {
            $compteurs['avs_invalides']++;
        }

        $participant = $enfant
            ? $this->participant($payeur, false, $v('Prénom enfant'), $v('Nom enfant'), $this->date($v('Date de naissance enfant')), [
                'avs' => $avs, 'mobile' => $this->mobile($v('Mobile enfant')), 'email' => Str::lower($v('E-mail enfant')) ?: null,
                'droit_image' => $this->ouiNon($v("Droit d'image enfant")), 'autorisation_soins' => $this->ouiNon($v('Autorisation soins enfant')),
                'no_fsg' => $this->noFsg($v('No FSG')),
            ])
            : $this->participant($payeur, true, $v('Prénom adulte'), $v('Nom adulte'), $this->date($v('Date de naissance adulte')), [
                'avs' => $avs, 'droit_image' => $this->ouiNon($v("Droit d'image adulte")), 'etudiant' => $this->ouiNon($v('Etudiant')),
                'no_fsg' => $this->noFsg($v('No FSG')),
            ]);

        $coursOrigine = $v('Cours');
        $dateInscription = $this->dateHeure($v("Date GMT d'inscription"));

        $deja = Inscription::where('participant_id', $participant->id)->where('cours_origine', $coursOrigine)
            ->where('date_inscription', $dateInscription)->exists();

        if ($deja) {
            $compteurs['deja']++;

            return;
        }

        [$statut, $aFacturer] = self::STATUTS[Str::lower(Str::ascii($v('Statut')))] ?? ['nouvelle', false];
        $coursId = $this->cours($coursOrigine);

        if ($coursId === null) {
            $compteurs['sans_cours']++;
        }

        Inscription::create([
            'participant_id' => $participant->id,
            'cours_id' => $coursId,
            'cours_origine' => Str::limit($coursOrigine, 150, ''),
            'statut' => $statut,
            'a_facturer' => $aFacturer,
            'date_inscription' => $dateInscription,
            'conditions_acceptees' => true,
            'benevolat_accepte' => true,
        ]);

        $compteurs['importees']++;
    }

    private function payeur(callable $v): Payeur
    {
        $cle = Str::lower(Str::ascii($v('E-Mail adulte').'|'.$v('Prénom adulte').'|'.$v('Nom adulte')));

        return $this->payeurs[$cle] ??= Payeur::query()
            ->where('email', Str::lower($v('E-Mail adulte')) ?: null)
            ->where('prenom', $v('Prénom adulte'))
            ->where('nom', $v('Nom adulte'))
            ->first() ?? Payeur::create([
                'prenom' => Str::limit($v('Prénom adulte'), 100, ''),
                'nom' => Str::limit($v('Nom adulte'), 100, ''),
                'mobile' => $this->mobile($v('Mobile adulte')),
                'telephone' => Str::limit($v('Téléphone'), 30, '') ?: null,
                'email' => Str::lower($v('E-Mail adulte')) ?: null,
                'rue' => Str::limit($v('Rue'), 150, '') ?: null,
                'numero' => Str::limit($v('N°'), 20, '') ?: null,
                'npa' => Str::limit($v('Code postal'), 10, '') ?: null,
                'localite' => Str::limit($v('Localité'), 100, '') ?: null,
                'date_naissance' => $this->date($v('Date de naissance adulte')),
            ]);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function participant(Payeur $payeur, bool $estLePayeur, string $prenom, string $nom, ?string $naissance, array $details): Participant
    {
        $cle = $payeur->id.'|'.Str::lower(Str::ascii($prenom.'|'.$nom)).'|'.$naissance;

        $participant = $this->participants[$cle] ??= Participant::where('payeur_id', $payeur->id)
            ->where('prenom', $prenom)->where('nom', $nom)
            ->when($naissance, fn ($q) => $q->whereDate('date_naissance', $naissance), fn ($q) => $q->whereNull('date_naissance'))->first()
            ?? Participant::create(['payeur_id' => $payeur->id, 'est_le_payeur' => $estLePayeur, 'prenom' => Str::limit($prenom, 100, ''),
                'nom' => Str::limit($nom, 100, ''), 'date_naissance' => $naissance] + $details);

        // Une ligne plus récente peut compléter un renseignement manquant (ex. n° AVS).
        $manquants = array_filter($details, fn ($valeur, $champ) => $valeur !== null && $participant->getAttribute($champ) === null, ARRAY_FILTER_USE_BOTH);

        if ($manquants !== []) {
            $participant->fill($manquants)->save();
        }

        return $participant;
    }

    /**
     * Cours correspondant au libellé de l'ancien site (« Groupe », « Groupe - Jour », « Groupe - Jour 2 (Lieu) »).
     */
    private function cours(string $libelle): ?int
    {
        if (array_key_exists($libelle, $this->coursTrouves)) {
            return $this->coursTrouves[$libelle];
        }

        [$nomGroupe, $precision] = array_pad(array_map('trim', explode(' - ', $libelle, 2)), 2, '');
        $groupe = $this->groupeLePlusProche($nomGroupe);
        $id = null;

        if ($groupe !== null) {
            $tousLesCours = $groupe->cours;
            preg_match('/^(\p{L}+)\s*(\d+)?/u', Str::lower(Str::ascii($precision)), $m);
            $jour = self::JOURS[$m[1] ?? ''] ?? null;

            if ($jour !== null) {
                // Cours de ce jour (ou ayant une session ce jour), dans l'ordre des heures ; « Mardi 2 » = le 2e.
                $duJour = $tousLesCours->filter(fn (Cours $c) => $c->jour === $jour || $c->sessions->contains('jour', $jour))
                    ->sortBy(fn (Cours $c) => (string) ($c->heure_debut ?? $c->sessions->firstWhere('jour', $jour)?->heure_debut))->values();
                $id = $duJour->get(max(0, (int) ($m[2] ?? 1) - 1))?->id;
            } elseif ($tousLesCours->count() === 1) {
                $id = $tousLesCours->first()->id;
            }
        }

        return $this->coursTrouves[$libelle] = $id;
    }

    private function groupeLePlusProche(string $nom): ?Groupe
    {
        $cle = fn (string $texte) => trim((string) preg_replace('/\s*\(.*?\)\s*/', ' ', Str::lower(Str::ascii($texte))));
        $cherche = $cle($nom);
        $meilleur = null;
        $score = 0.0;

        foreach ($this->groupes as $groupe) {
            similar_text($cherche, $cle($groupe->nom), $pourcent);

            if ($pourcent > $score) {
                [$meilleur, $score] = [$groupe, $pourcent];
            }
        }

        return $score >= 85 ? $meilleur : null;
    }

    private function avs(string $saisie): ?string
    {
        $chiffres = preg_replace('/\D/', '', $saisie) ?? '';

        return strlen($chiffres) === 13 && str_starts_with($chiffres, '756')
            ? substr($chiffres, 0, 3).'.'.substr($chiffres, 3, 4).'.'.substr($chiffres, 7, 4).'.'.substr($chiffres, 11, 2)
            : null;
    }

    private function mobile(string $saisie): ?string
    {
        if ($saisie === '') {
            return null;
        }

        return NumeroMobile::normaliser($saisie) ?? Str::limit($saisie, 30, '');
    }

    private function noFsg(string $saisie): ?string
    {
        return preg_match('/\d/', $saisie) ? Str::limit($saisie, 20, '') : null;
    }

    private function ouiNon(string $saisie): ?bool
    {
        return match (Str::lower($saisie)) {
            'oui' => true,
            'non' => false,
            default => null,
        };
    }

    private function date(string $saisie): ?string
    {
        if ($saisie === '') {
            return null;
        }

        // Format de l'export (jj/mm/aaaa), ou nombre de jours d'Excel.
        if (is_numeric($saisie)) {
            return Carbon::create(1899, 12, 30)->addDays((int) $saisie)->toDateString();
        }

        try {
            return Carbon::createFromFormat('d/m/Y', $saisie)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function dateHeure(string $saisie): ?Carbon
    {
        if (is_numeric($saisie)) {
            return Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')->addSeconds((int) round((float) $saisie * 86400))->seconds(0);
        }

        try {
            return $saisie === '' ? null : Carbon::createFromFormat('d/m/Y H:i', $saisie, 'UTC')->seconds(0);
        } catch (Throwable) {
            return null;
        }
    }
}
