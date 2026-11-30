<?php

namespace App\Livewire\Inscriptions;

use App\Livewire\Concerns\TrieParGlisser;
use App\Models\Inscription;
use App\Services\ListeInscriptions;
use Illuminate\Contracts\View\View;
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
    public array $statuts = Inscription::STATUTS_ACTIFS;

    public string $recherche = '';

    public string $tri = 'date';

    public string $sens = 'desc';

    public int $limite = 100;

    public ?string $confirmation = null;

    /** Colonnes masquées par défaut (affichables par « Colonnes »). */
    private const MASQUEES_PAR_DEFAUT = ['age', 'no_fsg', 'adresse', 'droit_image', 'soins', 'remarque'];

    public function mount(): void
    {
        $vue = session(ListeInscriptions::CLE_SESSION, []);
        $this->colonnes = $vue['colonnes'] ?? array_values(array_diff(array_keys(ListeInscriptions::COLONNES), self::MASQUEES_PAR_DEFAUT));
        $this->filtres = $vue['filtres'] ?? [];
        $this->statuts = $vue['statuts'] ?? Inscription::STATUTS_ACTIFS;
        $this->recherche = $vue['recherche'] ?? '';
        $this->tri = $vue['tri'] ?? 'date';
        $this->sens = $vue['sens'] ?? 'desc';
        $this->nettoyer();
    }

    /**
     * Glisser-déposer d'un en-tête de colonne.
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
        $this->statuts = Inscription::STATUTS_ACTIFS;
    }

    public function reinitialiserColonnes(): void
    {
        $this->colonnes = array_values(array_diff(array_keys(ListeInscriptions::COLONNES), self::MASQUEES_PAR_DEFAUT));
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
            'recherche' => $this->recherche, 'tri' => $this->tri, 'sens' => $this->sens,
        ]]);

        $lignes = $liste->lignes(auth()->user(), $this->filtres, $this->statuts, $this->recherche, $this->tri, $this->sens);

        return view('livewire.inscriptions.gestion-inscriptions', [
            'lignes' => $lignes->take($this->limite),
            'total' => $lignes->count(),
            'libelles' => ListeInscriptions::COLONNES,
            'voitTout' => $liste->voitTout(auth()->user()),
        ]);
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
    }
}
