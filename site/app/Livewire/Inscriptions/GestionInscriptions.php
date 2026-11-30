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
 * (moniteur responsable). Filtre et recherche sur chaque colonne, colonnes déplaçables à la souris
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

    /** @var array<int, string> statuts affichés (vide = tous) */
    public array $statuts = Inscription::STATUTS_PAR_DEFAUT;

    public string $recherche = '';

    public string $tri = 'date';

    public string $sens = 'desc';

    public int $limite = 100;

    public ?string $confirmation = null;

    /** @var array<int, int> inscriptions cochées (exports, plus tard modifications en masse) */
    public array $selection = [];

    /** Colonnes masquées par défaut (affichables par « Colonnes »). */
    private const MASQUEES_PAR_DEFAUT = ['age', 'no_fsg', 'adresse', 'droit_image', 'soins', 'remarque'];

    public function mount(): void
    {
        $vue = session(ListeInscriptions::CLE_SESSION, []);
        $this->colonnes = $vue['colonnes'] ?? array_values(array_diff(array_keys(ListeInscriptions::COLONNES), self::MASQUEES_PAR_DEFAUT));
        $this->filtres = $vue['filtres'] ?? [];
        $this->statuts = $vue['statuts'] ?? Inscription::STATUTS_PAR_DEFAUT;
        $this->recherche = $vue['recherche'] ?? '';
        $this->tri = $vue['tri'] ?? 'date';
        $this->sens = $vue['sens'] ?? 'desc';
        $this->selection = $vue['selection'] ?? [];
        $this->nettoyer();
    }

    /**
     * Glisser-déposer d'un en-tête de colonne. La position reçue compte aussi la colonne des cases à cocher (la 1re).
     */
    public function trierColonnes(string $colonne, int $position): void
    {
        $this->colonnes = array_values(array_map('strval', $this->placerDansListe($this->colonnes, $colonne, max(0, $position - 1))));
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
        $this->statuts = Inscription::STATUTS_PAR_DEFAUT;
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
            'colonnes' => $this->colonnes, 'filtres' => $this->filtres, 'statuts' => $this->statuts,
            'recherche' => $this->recherche, 'tri' => $this->tri, 'sens' => $this->sens, 'selection' => $this->selection,
        ]]);

        $lignes = $this->lignesFiltrees($liste);
        $ids = $lignes->map(fn (array $ligne) => $ligne['inscription']->id)->all();

        return view('livewire.inscriptions.gestion-inscriptions', [
            'lignes' => $lignes->take($this->limite),
            'total' => $lignes->count(),
            'toutCoche' => $ids !== [] && array_diff($ids, $this->selection) === [],
            'libelles' => ListeInscriptions::COLONNES,
            'voitTout' => $liste->voitTout(auth()->user()),
        ]);
    }

    /**
     * @return Collection<int, array{inscription: Inscription, valeurs: array<string, string>}>
     */
    private function lignesFiltrees(ListeInscriptions $liste): Collection
    {
        return $liste->lignes(auth()->user(), $this->filtres, $this->statuts, $this->recherche, $this->tri, $this->sens);
    }

    /**
     * Garde uniquement des valeurs connues (les propriétés publiques peuvent être modifiées par le navigateur).
     */
    private function nettoyer(): void
    {
        $this->colonnes = array_values(array_intersect(array_unique(array_map('strval', $this->colonnes)), array_keys(ListeInscriptions::COLONNES)));
        $this->filtres = array_map(fn ($texte) => mb_substr((string) $texte, 0, 100), array_intersect_key($this->filtres, ListeInscriptions::COLONNES));
        $this->statuts = array_values(array_intersect(array_map('strval', $this->statuts), array_keys(Inscription::STATUTS)));
        $this->tri = array_key_exists($this->tri, ListeInscriptions::COLONNES) ? $this->tri : 'date';
        $this->sens = $this->sens === 'asc' ? 'asc' : 'desc';
        $this->recherche = mb_substr($this->recherche, 0, 100);
        $this->selection = array_values(array_unique(array_filter(array_map('intval', $this->selection))));
    }
}
