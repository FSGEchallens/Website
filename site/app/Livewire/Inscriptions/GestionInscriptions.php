<?php

namespace App\Livewire\Inscriptions;

use App\Livewire\Concerns\TrieParGlisser;
use App\Models\Inscription;
use App\Services\ListeInscriptions;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Gestion des inscriptions : le comité voit toutes les inscriptions, un moniteur celles de ses cours
 * (moniteur responsable). Filtre sur chaque colonne comme dans Excel (texte tapé + liste de valeurs à cocher,
 * la liste n'est calculée que pour le filtre ouvert), recherche globale, colonnes déplaçables à la souris
 * (glisser l'en-tête), colonnes masquables, changement de statut et export (Excel, CSV, subsides, liste PDF).
 *
 * Les choix (colonnes, filtres) sont gardés en session : les exports reprennent exactement la liste affichée.
 */
#[Title('Inscriptions')]
class GestionInscriptions extends Component
{
    use TrieParGlisser;

    /** @var array<int, string> colonnes affichées, dans l'ordre */
    public array $colonnes = [];

    /** @var array<string, string> colonne => texte cherché */
    public array $filtres = [];

    /** @var array<string, array<int, string>> colonne => valeurs cochées dans la liste du filtre */
    public array $choix = [];

    /** Colonne dont la liste de filtre est ouverte. */
    public ?string $filtreOuvert = null;

    public string $recherche = '';

    public string $tri = 'date';

    public string $sens = 'desc';

    public int $limite = 100;

    public ?string $confirmation = null;

    /** Charger aussi les démissions et annulations (non chargées par défaut, pour la rapidité). */
    public bool $avecTermines = false;

    /** @var array<int, int> inscriptions cochées (exports, plus tard modifications en masse) */
    public array $selection = [];

    /** Nombre maximal de valeurs affichées dans la liste d'un filtre (au-delà : affiner en tapant). */
    private const VALEURS_MAX = 200;

    /** Colonnes masquées par défaut (affichables par « Colonnes »). */
    private const MASQUEES_PAR_DEFAUT = ['age', 'no_fsg', 'mobile', 'email', 'droit_image', 'soins', 'telephone_r', 'adresse', 'remarque'];

    public function mount(): void
    {
        $vue = session(ListeInscriptions::CLE_SESSION, []);
        $this->colonnes = $vue['colonnes'] ?? array_values(array_diff(array_keys(ListeInscriptions::COLONNES), self::MASQUEES_PAR_DEFAUT));
        $this->filtres = $vue['filtres'] ?? [];
        $this->choix = $vue['choix'] ?? self::choixParDefaut();
        $this->recherche = $vue['recherche'] ?? '';
        $this->tri = $vue['tri'] ?? 'date';
        $this->sens = $vue['sens'] ?? 'desc';
        $this->selection = $vue['selection'] ?? [];
        $this->avecTermines = (bool) ($vue['avec_termines'] ?? false);
        $this->nettoyer();
    }

    /**
     * Glisser-déposer d'un en-tête de colonne. Livewire donne la position parmi les en-têtes déplaçables
     * (la colonne des cases à cocher n'est pas comptée).
     */
    public function trierColonnes(string $colonne, int $position): void
    {
        $this->colonnes = array_values(array_map('strval', $this->placerDansListe($this->colonnes, $colonne, $position)));
    }

    public function basculerColonne(string $colonne): void
    {
        if (! array_key_exists($colonne, ListeInscriptions::COLONNES)) {
            return;
        }

        $this->colonnes = in_array($colonne, $this->colonnes, true)
            ? array_values(array_diff($this->colonnes, [$colonne]))
            : [...$this->colonnes, $colonne];
    }

    public function trierPar(string $colonne): void
    {
        if (! array_key_exists($colonne, ListeInscriptions::COLONNES)) {
            return;
        }

        $this->sens = $this->tri === $colonne && $this->sens === 'asc' ? 'desc' : 'asc';
        $this->tri = $colonne;
    }

    public function effacerFiltres(): void
    {
        $this->filtres = [];
        $this->recherche = '';
        $this->choix = [];
    }

    public function ouvrirFiltre(string $colonne): void
    {
        $this->filtreOuvert = array_key_exists($colonne, ListeInscriptions::COLONNES) ? $colonne : null;
    }

    /**
     * Ferme la liste de cette colonne seulement (si on passe directement à un autre filtre, celui-ci reste ouvert).
     */
    public function fermerFiltre(string $colonne): void
    {
        if ($this->filtreOuvert === $colonne) {
            $this->filtreOuvert = null;
        }
    }

    /**
     * Coche toutes les valeurs proposées (celles qui correspondent au texte tapé).
     */
    public function toutCocher(string $colonne, ListeInscriptions $liste): void
    {
        if (! array_key_exists($colonne, ListeInscriptions::COLONNES)) {
            return;
        }

        $proposees = array_map('strval', array_keys($this->valeursProposees($liste, $colonne)));
        $this->choix[$colonne] = array_values(array_unique([...($this->choix[$colonne] ?? []), ...$proposees]));
    }

    /**
     * Vide le filtre d'une colonne (valeurs cochées et texte).
     */
    public function viderFiltre(string $colonne): void
    {
        unset($this->choix[$colonne], $this->filtres[$colonne]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private static function choixParDefaut(): array
    {
        return ['statut' => array_map(fn ($statut) => Inscription::STATUTS[$statut], Inscription::STATUTS_PAR_DEFAUT)];
    }

    /**
     * @return array<string, int>
     */
    private function valeursProposees(ListeInscriptions $liste, string $colonne): array
    {
        return $liste->valeursDistinctes($liste->toutesLesLignes(auth()->user(), null, $this->avecTermines), $colonne, $this->filtres, $this->choix, $this->recherche);
    }

    public function reinitialiserColonnes(): void
    {
        $this->colonnes = array_values(array_diff(array_keys(ListeInscriptions::COLONNES), self::MASQUEES_PAR_DEFAUT));
    }

    /**
     * Coche toutes les lignes de la liste filtrée (y compris celles pas encore affichées), ou décoche tout si elles le sont déjà.
     */
    public function basculerSelection(ListeInscriptions $liste): void
    {
        $ids = $this->lignesFiltrees($liste)->map(fn (array $ligne) => $ligne['inscription']->id)->all();

        $this->selection = $ids !== [] && array_diff($ids, $this->selection) === []
            ? array_values(array_diff($this->selection, $ids))
            : array_values(array_unique([...$this->selection, ...$ids]));
    }

    public function viderSelection(): void
    {
        $this->selection = [];
    }

    public function afficherPlus(): void
    {
        $this->limite += 100;
    }

    public function changerStatut(int $id, string $statut, ListeInscriptions $liste): void
    {
        if (! array_key_exists($statut, Inscription::STATUTS)) {
            return;
        }

        $inscription = $liste->requete(auth()->user())->findOrFail($id);
        $inscription->update(['statut' => $statut, 'a_facturer' => $statut === 'inscrit' && $inscription->a_facturer]);
        $this->confirmation = 'Statut de '.$inscription->participant?->nomComplet().' : '.$inscription->libelleStatut().'.';
    }

    public function render(ListeInscriptions $liste): View
    {
        $this->nettoyer();
        session([ListeInscriptions::CLE_SESSION => [
            'colonnes' => $this->colonnes, 'filtres' => $this->filtres, 'choix' => $this->choix,
            'recherche' => $this->recherche, 'tri' => $this->tri, 'sens' => $this->sens, 'selection' => $this->selection,
            'avec_termines' => $this->avecTermines,
        ]]);

        $toutes = $liste->toutesLesLignes(auth()->user(), null, $this->avecTermines);
        $lignes = $liste->trier($liste->filtrer($toutes, $this->filtres, $this->choix, $this->recherche), $this->tri, $this->sens);
        $ids = $lignes->map(fn (array $ligne) => $ligne['inscription']->id)->all();
        $proposees = $this->filtreOuvert === null ? [] : $liste->valeursDistinctes($toutes, $this->filtreOuvert, $this->filtres, $this->choix, $this->recherche);

        return view('livewire.inscriptions.gestion-inscriptions', [
            'lignes' => $lignes->take($this->limite),
            'total' => $lignes->count(),
            'toutCoche' => $ids !== [] && array_diff($ids, $this->selection) === [],
            'libelles' => ListeInscriptions::COLONNES,
            'voitTout' => $liste->voitTout(auth()->user()),
            'nombreTermines' => $this->avecTermines ? null : $liste->requete(auth()->user())->whereIn('statut', Inscription::STATUTS_TERMINES)->count(),
            'proposees' => array_slice($proposees, 0, self::VALEURS_MAX, true),
            'proposeesEnTrop' => max(0, count($proposees) - self::VALEURS_MAX),
        ]);
    }

    /**
     * @return Collection<int, array{inscription: Inscription, valeurs: array<string, string>}>
     */
    private function lignesFiltrees(ListeInscriptions $liste): Collection
    {
        return $liste->lignes(auth()->user(), $this->filtres, $this->choix, $this->recherche, $this->tri, $this->sens, null, $this->avecTermines);
    }

    /**
     * Garde uniquement des valeurs connues (les propriétés publiques peuvent être modifiées par le navigateur).
     */
    private function nettoyer(): void
    {
        $this->colonnes = array_values(array_intersect(array_unique(array_map('strval', $this->colonnes)), array_keys(ListeInscriptions::COLONNES)));
        $this->filtres = array_map(fn ($texte) => mb_substr((string) $texte, 0, 100), array_intersect_key($this->filtres, ListeInscriptions::COLONNES));
        // Chaque filtre est une liste de valeurs (texte). Une valeur non-texte (ex. « true ») est écartée.
        $this->choix = array_filter(array_map(
            fn ($valeurs) => array_values(array_unique(array_map(fn ($v) => mb_substr($v, 0, 200), array_filter((array) $valeurs, 'is_string')))),
            array_intersect_key($this->choix, ListeInscriptions::COLONNES),
        ), fn ($valeurs) => $valeurs !== []);
        $this->filtreOuvert = array_key_exists((string) $this->filtreOuvert, ListeInscriptions::COLONNES) ? $this->filtreOuvert : null;

        // La liste ouverte doit exister (même vide) : sinon les cases à cocher seraient liées à une seule valeur oui/non
        // et se cocheraient toutes ensemble.
        if ($this->filtreOuvert !== null) {
            $this->choix[$this->filtreOuvert] ??= [];
        }
        $this->tri = array_key_exists($this->tri, ListeInscriptions::COLONNES) ? $this->tri : 'date';
        $this->sens = $this->sens === 'asc' ? 'asc' : 'desc';
        $this->recherche = mb_substr($this->recherche, 0, 100);
        $this->selection = array_values(array_unique(array_filter(array_map('intval', $this->selection))));
    }
}
