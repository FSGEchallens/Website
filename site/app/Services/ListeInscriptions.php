<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Cours;
use App\Models\Inscription;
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
 */
class ListeInscriptions
{
    /** Colonnes disponibles : clé => libellé. Ordre par défaut de la page. */
    public const COLONNES = [
        'date' => 'Inscrit le',
        'statut' => 'Statut',
        'groupe' => 'Groupe',
        'cours' => 'Cours',
        'prenom' => 'Prénom',
        'nom' => 'Nom',
        'naissance' => 'Naissance',
        'age' => 'Âge',
        'avs' => 'N° AVS',
        'no_fsg' => 'N° FSG',
        'payeur' => 'Payeur',
        'mobile' => 'Mobile',
        'email' => 'E-mail',
        'adresse' => 'Adresse',
        'droit_image' => 'Photos',
        'soins' => 'Soins',
        'remarque' => 'Remarque',
    ];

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
        $requete = Inscription::query()->with(['participant.payeur', 'cours.groupe']);

        return $this->voitTout($user) ? $requete : $requete->whereIn('cours_id', $this->idsCoursResponsable($user));
    }

    /**
     * Lignes affichées : une par inscription, valeurs en texte, filtrées et triées.
     *
     * @param  array<string, string>  $filtres  colonne => texte cherché
     * @param  array<int, string>  $statuts  statuts gardés (vide = tous)
     * @param  array<int, int>|null  $ids  inscriptions choisies (cases cochées) : remplacent les filtres
     * @return Collection<int, array{inscription: Inscription, valeurs: array<string, string>}>
     */
    public function lignes(User $user, array $filtres = [], array $statuts = [], string $recherche = '', string $tri = 'date', string $sens = 'desc', ?array $ids = null): Collection
    {
        if ($ids !== null) {
            [$filtres, $statuts, $recherche] = [[], [], ''];
        }

        $requete = $this->requete($user)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->when($statuts !== [], fn ($q) => $q->whereIn('statut', $statuts));
        $filtres = array_filter(array_map(fn ($texte) => $this->normaliser((string) $texte), $filtres), fn ($texte) => $texte !== '');
        $recherche = $this->normaliser($recherche);

        $lignes = $requete->get()
            ->map(fn (Inscription $inscription) => ['inscription' => $inscription, 'valeurs' => $this->valeurs($inscription)])
            ->filter(function (array $ligne) use ($filtres, $recherche): bool {
                foreach ($filtres as $colonne => $texte) {
                    if (! str_contains($this->normaliser($ligne['valeurs'][$colonne] ?? ''), $texte)) {
                        return false;
                    }
                }

                return $recherche === '' || str_contains($this->normaliser(implode(' ', $ligne['valeurs'])), $recherche);
            });

        $cleTri = fn (array $ligne) => match ($tri) {
            'date' => $ligne['inscription']->date_inscription?->timestamp ?? 0,
            'naissance' => $ligne['inscription']->participant?->date_naissance?->timestamp ?? 0,
            'age' => (int) ($ligne['valeurs']['age'] ?? 0),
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
            'groupe' => $inscription->cours?->groupe?->nom ?? '',
            'cours' => $inscription->cours?->libelle() ?? ($inscription->cours_origine ? $inscription->cours_origine.' (à relier)' : ''),
            'prenom' => (string) $participant?->prenom,
            'nom' => (string) $participant?->nom,
            'naissance' => $participant?->date_naissance?->format('d.m.Y') ?? '',
            'age' => (string) ($participant?->age() ?? ''),
            'avs' => (string) $participant?->avs,
            'no_fsg' => (string) $participant?->no_fsg,
            'payeur' => $participant?->est_le_payeur ? '(lui-même)' : (string) $payeur?->nomComplet(),
            'mobile' => (string) ($participant?->mobile ?: $payeur?->mobile),
            'email' => (string) ($participant?->email ?: $payeur?->email),
            'adresse' => (string) $payeur?->adresse(),
            'droit_image' => $ouiNon($participant?->droit_image),
            'soins' => $ouiNon($participant?->autorisation_soins),
            'remarque' => (string) $inscription->remarque,
        ];
    }

    private function normaliser(string $texte): string
    {
        return Str::lower(Str::ascii(trim($texte)));
    }
}
