<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Cours;
use App\Models\Inscription;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Liste des inscriptions visibles par une personne, avec filtres par colonne : utilisée par la page de gestion
 * et par les exports (Excel, CSV, liste PDF).
 *
 * - Comité et administrateur : toutes les inscriptions.
 * - Moniteur : celles des cours (ou sessions) dont il est moniteur responsable (« Principal »).
 *
 * Les filtres sont faits en PHP (quelques centaines de lignes) car le n° AVS est chiffré dans la base.
 * Chaque colonne a un filtre « contient » (texte tapé) et une liste de valeurs à cocher, comme dans Excel.
 */
class ListeInscriptions
{
    /**
     * Toutes les colonnes : clé => libellé, dans l'ordre par défaut de la page.
     * (G) = gymnaste (participant), (R) = représentant légal ; sans lettre = l'inscription elle-même.
     * Les colonnes de nom et d'adresse proposées dépendent des paramètres du tableau (MODES_NOM, MODES_ADRESSE).
     */
    public const COLONNES = [
        'date' => 'Inscrit le',
        'statut' => 'Statut',
        'a_facturer' => 'À facturer',
        'info_facturation' => 'Info facturation',
        'cours' => 'Groupe / cours',
        'prenom' => 'Prénom (G)',
        'nom' => 'Nom (G)',
        'prenom_nom' => 'Prénom Nom (G)',
        'nom_prenom' => 'Nom Prénom (G)',
        'naissance' => 'Naissance (G)',
        'sexe' => 'Sexe (G)',
        'nationalite' => 'Nationalité (G)',
        'langue' => 'Langue maternelle (G)',
        'avs' => 'N° AVS (G)',
        'no_fsg' => 'N° FSG (G)',
        'mobile' => 'Mobile (G)',
        'email' => 'E-mail (G)',
        'droit_image' => 'Photos (G)',
        'soins' => 'Soins (G)',
        'prenom_r' => 'Prénom (R)',
        'nom_r' => 'Nom (R)',
        'prenom_nom_r' => 'Prénom Nom (R)',
        'nom_prenom_r' => 'Nom Prénom (R)',
        'mobile_r' => 'Mobile (R)',
        'email_r' => 'E-mail (R)',
        'rue_r' => 'Rue (R)',
        'numero_r' => 'N° (R)',
        'npa_r' => 'NPA (R)',
        'localite_r' => 'Localité (R)',
        'pays_r' => 'Pays (R)',
        'rue_numero_r' => 'Rue et n° (R)',
        'npa_localite_r' => 'NPA et localité (R)',
        'adresse_r' => 'Adresse (R)',
        'remarque' => 'Remarque',
    ];

    /**
     * Paramètre « noms » : mode => [libellé, colonnes du gymnaste, colonnes du représentant].
     *
     * @var array<string, array{0: string, 1: array<int, string>, 2: array<int, string>}>
     */
    public const MODES_NOM = [
        'separe' => ['Prénom et nom dans deux colonnes', ['prenom', 'nom'], ['prenom_r', 'nom_r']],
        'prenom_nom' => ['« Prénom Nom » dans une colonne', ['prenom_nom'], ['prenom_nom_r']],
        'nom_prenom' => ['« Nom Prénom » dans une colonne', ['nom_prenom'], ['nom_prenom_r']],
    ];

    /**
     * Paramètre « adresse » (du représentant) : mode => [libellé, colonnes].
     *
     * @var array<string, array{0: string, 1: array<int, string>}>
     */
    public const MODES_ADRESSE = [
        'separe' => ['Rue, n°, NPA et localité dans quatre colonnes', ['rue_r', 'numero_r', 'npa_r', 'localite_r']],
        'deux' => ['« Rue n° » et « NPA localité » dans deux colonnes', ['rue_numero_r', 'npa_localite_r']],
        'une' => ['« Rue n°, NPA localité » dans une colonne', ['adresse_r']],
    ];

    /**
     * Colonnes proposées avec ces paramètres (dans l'ordre par défaut).
     *
     * @return array<string, string> clé => libellé
     */
    public static function colonnesDisponibles(string $modeNom, string $modeAdresse): array
    {
        $exclues = [];

        foreach (self::MODES_NOM as $mode => [, $gymnaste, $representant]) {
            if ($mode !== $modeNom) {
                $exclues = [...$exclues, ...$gymnaste, ...$representant];
            }
        }

        foreach (self::MODES_ADRESSE as $mode => [, $colonnes]) {
            if ($mode !== $modeAdresse) {
                $exclues = [...$exclues, ...$colonnes];
            }
        }

        return array_diff_key(self::COLONNES, array_flip($exclues));
    }

    /** Libellé d'une cellule vide dans les listes de filtre. */
    public const VIDE = '(vide)';

    /** Session : choix de la page (colonnes, filtres), repris par les exports. */
    public const CLE_SESSION = 'inscriptions.vue';

    public function voitTout(User $user): bool
    {
        return $user->aAuMoins(Role::Comite);
    }

    /**
     * Cours dont la personne est moniteur responsable (sur le cours ou sur une de ses sessions).
     *
     * @return array<int, int>
     */
    public function idsCoursResponsable(User $user): array
    {
        return Cours::with('sessions')->get()
            ->filter(fn (Cours $cours) => $cours->estMoniteurPrincipal($user->id)
                || $cours->sessions->contains(fn ($session) => $session->estMoniteurPrincipal($user->id)))
            ->pluck('id')->all();
    }

    /**
     * @return Builder<Inscription>
     */
    public function requete(User $user): Builder
    {
        $requete = Inscription::query()->with([
            'participant.payeur', 'cours.sessions', 'cours.groupe' => fn ($q) => $q->withCount('cours'),
        ]);

        return $this->voitTout($user) ? $requete : $requete->whereIn('cours_id', $this->idsCoursResponsable($user));
    }

    /**
     * Lignes affichées : une par inscription, valeurs en texte, filtrées et triées.
     *
     * @param  array<string, string>  $filtres  colonne => texte cherché (« contient »)
     * @param  array<string, array<int, string>>  $choix  colonne => valeurs cochées (liste déroulante du filtre)
     * @param  array<int, int>|null  $ids  inscriptions choisies (cases cochées) : remplacent les filtres
     * @param  bool  $avecTermines  charger aussi les démissions et annulations
     * @return Collection<int, array{inscription: Inscription, valeurs: array<string, string>}>
     */
    public function lignes(User $user, array $filtres = [], array $choix = [], string $recherche = '', string $tri = 'date', string $sens = 'desc', ?array $ids = null, bool $avecTermines = true): Collection
    {
        $lignes = $this->toutesLesLignes($user, $ids, $avecTermines);

        if ($ids === null) {
            $lignes = $this->filtrer($lignes, $filtres, $choix, $recherche);
        }

        return $this->trier($lignes, $tri, $sens);
    }

    /**
     * Toutes les lignes visibles par la personne, sans filtre. Sans $avecTermines, les démissions et annulations
     * ne sont pas lues dans la base (chargement plus rapide). Des inscriptions cochées ($ids) sont toujours lues.
     *
     * @param  array<int, int>|null  $ids
     * @return Collection<int, array{inscription: Inscription, valeurs: array<string, string>}>
     */
    public function toutesLesLignes(User $user, ?array $ids = null, bool $avecTermines = true): Collection
    {
        return $this->requete($user)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->when($ids === null && ! $avecTermines, fn ($q) => $q->whereNotIn('statut', Inscription::STATUTS_TERMINES))
            ->get()
            ->map(fn (Inscription $inscription) => ['inscription' => $inscription, 'valeurs' => $this->valeurs($inscription)]);
    }

    /**
     * @param  Collection<int, array{inscription: Inscription, valeurs: array<string, string>}>  $lignes
     * @param  array<string, string>  $filtres
     * @param  array<string, array<int, string>>  $choix
     * @param  string|null  $sauf  colonne dont les valeurs cochées sont ignorées (pour construire sa propre liste)
     * @return Collection<int, array{inscription: Inscription, valeurs: array<string, string>}>
     */
    public function filtrer(Collection $lignes, array $filtres, array $choix, string $recherche, ?string $sauf = null): Collection
    {
        $filtres = array_filter(array_map(fn ($texte) => $this->normaliser((string) $texte), $filtres), fn ($texte) => $texte !== '');
        $choix = array_filter(array_diff_key($choix, [(string) $sauf => true]), fn ($valeurs) => $valeurs !== []);
        // Une colonne avec des valeurs cochées : son texte ne sert qu'à chercher dans sa liste, pas à filtrer les lignes.
        $filtres = array_diff_key($filtres, $choix);
        $recherche = $this->normaliser($recherche);

        return $lignes->filter(function (array $ligne) use ($filtres, $choix, $recherche): bool {
            foreach ($choix as $colonne => $valeurs) {
                if (! in_array(self::libelleValeur($ligne['valeurs'][$colonne] ?? ''), $valeurs, true)) {
                    return false;
                }
            }

            foreach ($filtres as $colonne => $texte) {
                if (! str_contains($this->normaliser($ligne['valeurs'][$colonne] ?? ''), $texte)) {
                    return false;
                }
            }

            return $recherche === '' || str_contains($this->normaliser(implode(' ', $ligne['valeurs'])), $recherche);
        })->values();
    }

    /**
     * Valeurs proposées dans la liste déroulante d'une colonne (avec leur nombre de lignes), selon les autres filtres
     * et le texte tapé dans ce filtre.
     *
     * @param  Collection<int, array{inscription: Inscription, valeurs: array<string, string>}>  $lignes
     * @param  array<string, string>  $filtres
     * @param  array<string, array<int, string>>  $choix
     * @return array<string, int> valeur => nombre
     */
    public function valeursDistinctes(Collection $lignes, string $colonne, array $filtres, array $choix, string $recherche): array
    {
        $compte = $this->filtrer($lignes, $filtres, $choix, $recherche, $colonne)
            ->countBy(fn (array $ligne) => self::libelleValeur($ligne['valeurs'][$colonne] ?? ''))
            ->all();

        if ($colonne === 'statut') {
            $ordre = array_flip(array_values(Inscription::STATUTS));
            uksort($compte, fn ($a, $b) => [$ordre[$a] ?? 99, $a] <=> [$ordre[$b] ?? 99, $b]);
        } else {
            uksort($compte, fn ($a, $b) => strnatcmp($this->normaliser((string) $a), $this->normaliser((string) $b)));
        }

        return $compte;
    }

    /**
     * Une cellule vide est proposée sous la forme « (vide) ».
     */
    public static function libelleValeur(string $valeur): string
    {
        return $valeur === '' ? self::VIDE : $valeur;
    }

    /**
     * @param  Collection<int, array{inscription: Inscription, valeurs: array<string, string>}>  $lignes
     * @return Collection<int, array{inscription: Inscription, valeurs: array<string, string>}>
     */
    public function trier(Collection $lignes, string $tri, string $sens): Collection
    {
        $cleTri = fn (array $ligne) => match ($tri) {
            'date' => $ligne['inscription']->date_inscription?->timestamp ?? 0,
            'naissance' => $ligne['inscription']->participant?->date_naissance?->timestamp ?? 0,
            default => $this->normaliser($ligne['valeurs'][$tri] ?? ''),
        };

        return $lignes->sortBy($cleTri, SORT_REGULAR, $sens === 'desc')->values();
    }

    /**
     * @return array<string, string>
     */
    public function valeurs(Inscription $inscription): array
    {
        $participant = $inscription->participant;
        $payeur = $participant?->payeur;
        $ouiNon = fn (?bool $valeur) => $valeur === null ? '' : ($valeur ? 'Oui' : 'Non');

        return [
            'date' => $inscription->date_inscription?->timezone('Europe/Zurich')->format('d.m.Y H:i') ?? '',
            'statut' => $inscription->libelleStatut(),
            'a_facturer' => $inscription->libelleFacturation(),
            'info_facturation' => (string) $inscription->info_facturation,
            'cours' => $this->libelleCours($inscription),
            // Pas une colonne du tableau : utilisé par l'export des subsides.
            'groupe' => $inscription->cours?->groupe?->nom ?? '',
            'prenom' => (string) $participant?->prenom,
            'nom' => (string) $participant?->nom,
            'prenom_nom' => trim($participant?->prenom.' '.$participant?->nom),
            'nom_prenom' => trim($participant?->nom.' '.$participant?->prenom),
            'naissance' => $participant?->date_naissance?->format('d.m.Y') ?? '',
            'sexe' => Participant::SEXES[$participant?->sexe ?? ''] ?? '',
            'nationalite' => Participant::NATIONALITES[$participant?->nationalite ?? ''] ?? '',
            'langue' => Participant::LANGUES[$participant?->langue_maternelle ?? ''] ?? '',
            'avs' => (string) $participant?->avs,
            'no_fsg' => (string) $participant?->no_fsg,
            'prenom_r' => (string) $payeur?->prenom,
            'nom_r' => (string) $payeur?->nom,
            'prenom_nom_r' => trim($payeur?->prenom.' '.$payeur?->nom),
            'nom_prenom_r' => trim($payeur?->nom.' '.$payeur?->prenom),
            // Un adulte inscrit lui-même a ses coordonnées sur la fiche du représentant légal (lui-même).
            'mobile' => (string) ($participant?->mobile ?: ($participant?->est_le_payeur ? $payeur?->mobile : '')),
            'email' => (string) ($participant?->email ?: ($participant?->est_le_payeur ? $payeur?->email : '')),
            'mobile_r' => (string) $payeur?->mobile,
            'email_r' => (string) $payeur?->email,
            'rue_r' => (string) $payeur?->rue,
            'numero_r' => (string) $payeur?->numero,
            'npa_r' => (string) $payeur?->npa,
            'localite_r' => (string) $payeur?->localite,
            'pays_r' => $payeur ? ($payeur->pays ?: 'CH') : '',
            'rue_numero_r' => trim($payeur?->rue.' '.$payeur?->numero),
            'npa_localite_r' => trim($payeur?->npa.' '.$payeur?->localite),
            'adresse_r' => (string) $payeur?->adresse(),
            'droit_image' => $ouiNon($participant?->droit_image),
            'soins' => $ouiNon($participant?->autorisation_soins),
            'remarque' => (string) $inscription->remarque,
        ];
    }

    /**
     * « Groupe » s'il n'a qu'un cours, sinon « Groupe – cours » (horaire, nom du cours ou horaires des sessions).
     */
    public function libelleCours(Inscription $inscription): string
    {
        $cours = $inscription->cours;

        if ($cours === null) {
            return $inscription->cours_origine ? $inscription->cours_origine.' (à relier)' : '';
        }

        $groupe = (string) $cours->groupe?->nom;

        if (($cours->groupe?->cours_count ?? 2) <= 1) {
            return $groupe;
        }

        $detail = $cours->nom ?: ($cours->libelleHoraire()
            ?? $cours->sessions->map(fn ($session) => $session->libelleHoraire())->filter()->implode(' + ')) ?: 'cours sans horaire';

        return trim($groupe.' – '.$detail, ' –');
    }

    private function normaliser(string $texte): string
    {
        return Str::lower(Str::ascii(trim($texte)));
    }
}
