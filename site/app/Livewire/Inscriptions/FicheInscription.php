<?php

namespace App\Livewire\Inscriptions;

use App\Models\Cours;
use App\Models\Inscription;
use App\Models\Participant;
use App\Rules\NumeroAvs;
use App\Services\FusionFamilles;
use App\Services\ListeInscriptions;
use App\Support\Indicatifs;
use App\Support\NumeroMobile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Fiche d'une inscription (ouverte par un double-clic dans la liste) : inscription, gymnaste, représentant légal
 * et autres inscriptions de la famille que la personne a le droit de voir.
 *
 * « Modifier » (moniteur responsable, comité, administrateur) :
 * - inscription : statut, à facturer et cours (un moniteur ne change de cours qu'au sein du même groupe) ;
 * - gymnaste et représentant légal : tous les champs. Le représentant est commun à toute la famille.
 * Un n° AVS ou un mobile n'est vérifié que s'il est modifié (des données reprises de l'ancien site peuvent
 * être incomplètes). Chaque modification est inscrite au journal.
 *
 * L'administrateur peut supprimer l'inscription (ex. inscriptions de test) : le participant et le représentant
 * qui n'ont plus rien sont supprimés avec elle.
 */
#[Title('Inscription')]
class FicheInscription extends Component
{
    #[Locked]
    public int $inscriptionId;

    public bool $edition = false;

    /** @var array{statut: string, a_facturer: string, info_facturation: string, cours_id: string} */
    public array $inscriptionForm = ['statut' => '', 'a_facturer' => 'non', 'info_facturation' => '', 'cours_id' => ''];

    /** @var array<string, string> */
    public array $gymnaste = [];

    /** @var array<string, string> */
    public array $representant = [];

    public ?string $confirmation = null;

    private const CHAMPS_GYMNASTE = ['prenom', 'nom', 'date_naissance', 'sexe', 'nationalite', 'langue_maternelle', 'avs', 'no_fsg', 'mobile', 'email', 'droit_image', 'autorisation_soins', 'etudiant'];

    private const CHAMPS_REPRESENTANT = ['prenom', 'nom', 'rue', 'numero', 'npa', 'localite', 'pays', 'mobile', 'email', 'date_naissance'];

    /** Champs oui / non / non renseigné (listes « — / Oui / Non »). */
    private const CHAMPS_OUI_NON = ['droit_image', 'autorisation_soins', 'etudiant'];

    public function mount(int $inscription, ListeInscriptions $liste): void
    {
        $this->inscriptionId = $liste->requete(auth()->user())->findOrFail($inscription)->id;
    }

    public function modifier(ListeInscriptions $liste): void
    {
        $inscription = $this->inscription($liste);
        $participant = $inscription->participant;
        $payeur = $participant?->payeur;

        $this->inscriptionForm = [
            'statut' => $inscription->statut,
            'a_facturer' => array_key_exists((string) $inscription->a_facturer, Inscription::FACTURATION) ? $inscription->a_facturer : 'non',
            'info_facturation' => (string) $inscription->info_facturation,
            'cours_id' => (string) ($inscription->cours_id ?? ''),
        ];

        $this->gymnaste = [];
        foreach (self::CHAMPS_GYMNASTE as $champ) {
            $valeur = $participant?->getAttribute($champ);
            $this->gymnaste[$champ] = match (true) {
                in_array($champ, self::CHAMPS_OUI_NON, true) => $valeur === null ? '' : ($valeur ? '1' : '0'),
                $champ === 'date_naissance' => (string) $participant?->date_naissance?->format('Y-m-d'),
                default => (string) $valeur,
            };
        }

        $this->representant = [];
        foreach (self::CHAMPS_REPRESENTANT as $champ) {
            $this->representant[$champ] = match ($champ) {
                'date_naissance' => (string) $payeur?->date_naissance?->format('Y-m-d'),
                'pays' => (string) ($payeur?->pays ?: 'CH'),
                default => (string) $payeur?->getAttribute($champ),
            };
        }

        // Mobiles : pays (liste avec drapeaux) et numéro sans indicatif, comme dans la fiche membre.
        foreach (['gymnaste' => $participant?->mobile, 'representant' => $payeur?->mobile] as $partie => $mobile) {
            ['pays' => $pays, 'numero' => $numero] = NumeroMobile::separer($mobile);
            $this->{$partie}['mobile_pays'] = $pays;
            $this->{$partie}['mobile'] = $mobile ? $numero : '';
        }

        $this->confirmation = null;
        $this->resetValidation();
        $this->edition = true;
    }

    /**
     * Passer à « Inscrit » met « À facturer » à « Oui - normal » (on peut encore le changer avant d'enregistrer).
     */
    public function updatedInscriptionFormStatut(mixed $statut, ListeInscriptions $liste): void
    {
        if ($statut === 'inscrit' && $this->inscription($liste)->statut !== 'inscrit') {
            $this->inscriptionForm['a_facturer'] = 'oui_normal';
            $this->inscriptionForm['info_facturation'] = '';
        }
    }

    public function annuler(): void
    {
        $this->edition = false;
        $this->resetValidation();
    }

    public function enregistrer(ListeInscriptions $liste): void
    {
        $this->resetValidation();
        $inscription = $this->inscription($liste);
        $participant = $inscription->participant;
        $payeur = $participant?->payeur;
        abort_if($participant === null || $payeur === null, 404);

        // Adulte inscrit lui-même : nom, prénom et date de naissance des coordonnées (champs cachés) = ceux du gymnaste.
        if ($participant->est_le_payeur) {
            foreach (['prenom', 'nom', 'date_naissance'] as $champ) {
                $this->representant[$champ] = $this->gymnaste[$champ] ?? '';
            }
        }

        $coursPossibles = $this->coursPossibles($inscription, $liste)->pluck('id')->map(fn ($id) => (string) $id)->all();

        $donnees = Validator::make([
            'inscriptionForm' => $this->inscriptionForm, 'gymnaste' => $this->gymnaste, 'representant' => $this->representant,
        ], [
            'inscriptionForm.statut' => ['required', Rule::in(array_keys($inscription->statutsPossibles()))],
            'inscriptionForm.a_facturer' => ['required', Rule::in(array_keys(Inscription::FACTURATION))],
            'inscriptionForm.info_facturation' => ['nullable', 'string', 'max:255'],
            'inscriptionForm.cours_id' => [$liste->voitTout(auth()->user()) ? 'nullable' : 'required', Rule::in($coursPossibles)],
            'gymnaste.prenom' => ['required', 'string', 'max:50'],
            'gymnaste.nom' => ['required', 'string', 'max:50'],
            'gymnaste.sexe' => ['nullable', Rule::in(array_keys(Participant::SEXES))],
            'gymnaste.nationalite' => ['nullable', Rule::in(array_keys(Participant::NATIONALITES))],
            'gymnaste.langue_maternelle' => ['nullable', Rule::in(array_keys(Participant::LANGUES))],
            'gymnaste.date_naissance' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'gymnaste.avs' => ['nullable', 'string', 'max:20'],
            'gymnaste.no_fsg' => ['nullable', 'string', 'max:20'],
            'gymnaste.mobile' => ['nullable', 'string', 'max:30'],
            'gymnaste.mobile_pays' => ['required', Rule::in(array_keys(Indicatifs::liste()))],
            'gymnaste.email' => ['nullable', 'email', 'max:255'],
            'gymnaste.droit_image' => ['nullable', Rule::in(['', '0', '1'])],
            'gymnaste.autorisation_soins' => ['nullable', Rule::in(['', '0', '1'])],
            'gymnaste.etudiant' => ['nullable', Rule::in(['', '0', '1'])],
            'representant.prenom' => ['required', 'string', 'max:50'],
            'representant.nom' => ['required', 'string', 'max:50'],
            'representant.rue' => ['nullable', 'string', 'max:60'],
            'representant.numero' => ['nullable', 'string', 'max:10'],
            'representant.npa' => ['nullable', 'string', 'max:10'],
            'representant.localite' => ['nullable', 'string', 'max:40'],
            'representant.pays' => ['required', Rule::in(array_keys(Indicatifs::liste()))],
            'representant.mobile' => ['nullable', 'string', 'max:30'],
            'representant.mobile_pays' => ['required', Rule::in(array_keys(Indicatifs::liste()))],
            'representant.email' => ['nullable', 'email', 'max:255'],
            'representant.date_naissance' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
        ], [
            'inscriptionForm.statut.in' => 'Ce changement de statut n’est pas permis.',
            'inscriptionForm.cours_id.in' => 'Choisissez un cours de la liste.',
            'inscriptionForm.cours_id.required' => 'Choisissez un cours de la liste.',
        ], [
            'gymnaste.prenom' => 'prénom', 'gymnaste.nom' => 'nom', 'representant.prenom' => 'prénom', 'representant.nom' => 'nom',
            'gymnaste.date_naissance' => 'date de naissance', 'representant.date_naissance' => 'date de naissance',
            'gymnaste.email' => 'e-mail', 'representant.email' => 'e-mail',
        ])->validate();

        // N° AVS et mobiles : vérifiés et mis en forme seulement s'ils ont été modifiés.
        $avs = $this->texte($donnees['gymnaste']['avs'] ?? null);
        if ($avs !== $participant->avs && $avs !== null) {
            Validator::make(['gymnaste' => ['avs' => $avs]], ['gymnaste.avs' => [new NumeroAvs]])->validate();
            $avs = NumeroAvs::formater($avs);
        }

        $mobileGymnaste = $this->mobile($donnees['gymnaste']['mobile'] ?? null, $donnees['gymnaste']['mobile_pays'], $participant->mobile, 'gymnaste.mobile');
        $mobileRepresentant = $this->mobile($donnees['representant']['mobile'] ?? null, $donnees['representant']['mobile_pays'], $payeur->mobile, 'representant.mobile');
        $ouiNon = fn (?string $valeur) => $valeur === null || $valeur === '' ? null : $valeur === '1';
        $g = $donnees['gymnaste'];
        $r = $donnees['representant'];

        DB::transaction(function () use ($inscription, $participant, $payeur, $donnees, $avs, $mobileGymnaste, $mobileRepresentant, $ouiNon, $g, $r): void {
            $inscription->update([
                'statut' => $donnees['inscriptionForm']['statut'],
                'a_facturer' => $donnees['inscriptionForm']['a_facturer'],
                // L'info de facturation ne sert que pour « Oui - spécial ».
                'info_facturation' => $donnees['inscriptionForm']['a_facturer'] === 'oui_special'
                    ? $this->texte($donnees['inscriptionForm']['info_facturation'] ?? null) : null,
                'cours_id' => ($donnees['inscriptionForm']['cours_id'] ?? '') !== '' ? (int) $donnees['inscriptionForm']['cours_id'] : null,
            ]);

            $participant->update([
                'prenom' => $g['prenom'], 'nom' => $g['nom'],
                'date_naissance' => $this->texte($g['date_naissance'] ?? null),
                'sexe' => $this->texte($g['sexe'] ?? null),
                'nationalite' => $this->texte($g['nationalite'] ?? null),
                'langue_maternelle' => $this->texte($g['langue_maternelle'] ?? null),
                'avs' => $avs,
                'no_fsg' => $this->texte($g['no_fsg'] ?? null),
                'mobile' => $mobileGymnaste,
                'email' => $this->texte(mb_strtolower((string) ($g['email'] ?? ''))),
                'droit_image' => $ouiNon($g['droit_image'] ?? null),
                'autorisation_soins' => $ouiNon($g['autorisation_soins'] ?? null),
                'etudiant' => $ouiNon($g['etudiant'] ?? null),
            ]);

            $payeur->update([
                // Adulte inscrit lui-même : un seul nom (celui du gymnaste).
                'prenom' => $participant->est_le_payeur ? $g['prenom'] : $r['prenom'],
                'nom' => $participant->est_le_payeur ? $g['nom'] : $r['nom'],
                'rue' => $this->texte($r['rue'] ?? null), 'numero' => $this->texte($r['numero'] ?? null),
                'npa' => $this->texte($r['npa'] ?? null), 'localite' => $this->texte($r['localite'] ?? null),
                'pays' => $r['pays'],
                'mobile' => $mobileRepresentant,
                'email' => $this->texte(mb_strtolower((string) ($r['email'] ?? ''))),
                'date_naissance' => $this->texte($r['date_naissance'] ?? null),
            ]);
        });

        // Même représentant légal enregistré deux fois (ex. faute de frappe dans l'e-mail, corrigée) : les fiches
        // sont fusionnées dans celle-ci, avec les gymnastes en double.
        $fusion = app(FusionFamilles::class);
        $doublons = $fusion->doublonsDe($payeur->fresh());

        foreach ($doublons as $doublon) {
            $fusion->fusionnerPayeurs($payeur, $doublon);
        }

        $gymnastesFusionnes = $fusion->fusionnerGymnastes($payeur);
        $this->edition = false;

        // Un moniteur qui a mis l'inscription dans un cours dont il n'est pas responsable ne la voit plus.
        if (! $liste->requete(auth()->user())->whereKey($this->inscriptionId)->exists()) {
            session()->flash('confirmation', 'L’inscription de '.$participant->nomComplet().' a été enregistrée (elle est maintenant dans un autre cours).');
            $this->redirectRoute('inscriptions.gestion');

            return;
        }

        $this->confirmation = 'Les modifications ont été enregistrées.'
            .($doublons->isNotEmpty() || $gymnastesFusionnes > 0 ? ' Le même représentant légal était enregistré '.($doublons->count() + 1).' fois : les fiches ont été regroupées (gymnastes en double compris).' : '');
    }

    public function supprimer(ListeInscriptions $liste): void
    {
        $this->authorize('supprimer-inscription');

        $inscription = $this->inscription($liste);
        $nom = $inscription->participant?->nomComplet();

        DB::transaction(function () use ($inscription): void {
            $participant = $inscription->participant;
            $inscription->delete();

            if ($participant && ! $participant->inscriptions()->exists()) {
                $payeur = $participant->payeur;

                // Carte d'apprenti·e / étudiant·e : archivée au journal (restaurable), puis effacée.
                if ($participant->carte_etudiant && Storage::disk(Participant::DISQUE_CARTES)->exists($participant->carte_etudiant)) {
                    $participant->archiverFichier('carte_etudiant', Participant::DISQUE_CARTES, $participant->carte_etudiant);
                    Storage::disk(Participant::DISQUE_CARTES)->delete($participant->carte_etudiant);
                }

                $participant->delete();

                if ($payeur && ! $payeur->participants()->exists()) {
                    $payeur->delete();
                }
            }
        });

        session()->flash('confirmation', 'L’inscription de '.$nom.' a été supprimée.');
        $this->redirectRoute('inscriptions.gestion');
    }

    public function render(ListeInscriptions $liste): View
    {
        $inscription = $this->inscription($liste);
        $participant = $inscription->participant;
        $payeur = $participant?->payeur;

        $famille = $payeur === null ? collect() : $liste->requete(auth()->user())
            ->whereHas('participant', fn ($q) => $q->where('payeur_id', $payeur->id))
            ->whereKeyNot($inscription->id)
            // Démissions et annulations : pas affichées.
            ->whereNotIn('statut', Inscription::STATUTS_TERMINES)
            ->latest('date_inscription')->get();

        return view('livewire.inscriptions.fiche-inscription', [
            'inscription' => $inscription,
            'participant' => $participant,
            'payeur' => $payeur,
            'famille' => $famille,
            'historique' => $inscription->historique()->get(),
            'coursPossibles' => $this->edition ? $this->coursPossibles($inscription, $liste) : collect(),
            'ouiNon' => fn (?bool $valeur) => $valeur === null ? '—' : ($valeur ? 'Oui' : 'Non'),
        ]);
    }

    private function inscription(ListeInscriptions $liste): Inscription
    {
        return $liste->requete(auth()->user())->with('cours.sessions')->findOrFail($this->inscriptionId);
    }

    /**
     * Cours proposés : tous pour le comité ; pour un moniteur, ceux du même groupe que le cours actuel.
     *
     * @return Collection<int, Cours>
     */
    private function coursPossibles(Inscription $inscription, ListeInscriptions $liste): Collection
    {
        return Cours::with('groupe')
            ->when(! $liste->voitTout(auth()->user()), fn ($q) => $q->where('groupe_id', $inscription->cours?->groupe_id ?? 0))
            ->get()
            ->sortBy(fn (Cours $cours) => [(string) $cours->groupe?->nom, $cours->ordre, $cours->id])
            ->values();
    }

    private function texte(mixed $valeur): ?string
    {
        $valeur = trim((string) $valeur);

        return $valeur === '' ? null : $valeur;
    }

    /**
     * Mobile au format international ; vérifié seulement s'il a été modifié (un numéro repris de l'ancien site,
     * même mal saisi, est gardé tel quel s'il n'est pas touché).
     */
    private function mobile(mixed $saisie, string $pays, ?string $actuel, string $champ): ?string
    {
        $saisie = $this->texte($saisie);

        if ($saisie === null) {
            return null;
        }

        $inchange = ['pays' => $pays, 'numero' => $saisie] === NumeroMobile::separer($actuel);

        if ($inchange || $saisie === $actuel) {
            return $actuel;
        }

        return NumeroMobile::normaliser($saisie, $pays)
            ?? throw ValidationException::withMessages([$champ => 'Ce numéro de mobile n’est pas valable. Vérifiez le pays choisi et le nombre de chiffres.']);
    }
}
