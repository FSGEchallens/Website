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

    /** Modification en masse choisie pour les lignes cochées (« statut:inscrit », « a_facturer:oui_normal »…). */
    public string $modificationEnMasse = '';

    /** Charger aussi les démissions et annulations (non chargées par défaut, pour la rapidité). */
    public bool $avecTermines = false;

    /** @var array<int, int> inscriptions cochées (exports, plus tard modifications en masse) */
    public array $selection = [];

    /** Paramètre du tableau : noms en colonnes séparées ou dans une colonne (ListeInscriptions::MODES_NOM). */
    public string $modeNom = 'separe';

    /** Paramètre du tableau : adresse en 4 ou 2 colonnes (ListeInscriptions::MODES_ADRESSE). */
    public string $modeAdresse = 'separe';

    /** Nombre maximal de valeurs affichées dans la liste d'un filtre (au-delà : affiner en tapant). */
    private const VALEURS_MAX = 200;

    /** Colonnes affichées par défaut (avec les noms et l'adresse en colonnes séparées). */
    private const VISIBLES_PAR_DEFAUT = [
        'date', 'statut', 'a_facturer', 'info_facturation', 'cours', 'prenom', 'nom', 'naissance', 'avs',
        'prenom_r', 'nom_r', 'mobile_r', 'email_r', 'rue_r', 'numero_r', 'npa_r', 'localite_r',
    ];

    public function mount(): void
    {
        $vue = session(ListeInscriptions::CLE_SESSION, []);
        $this->modeNom = (string) ($vue['mode_nom'] ?? 'separe');
        $this->modeAdresse = (string) ($vue['mode_adresse'] ?? 'separe');
        $this->validerModes();
        $this->colonnes = $vue['colonnes'] ?? $this->colonnesParDefaut();
        // Anciennes colonnes « Représentant légal » et « Adresse » (avant les colonnes séparées).
        $this->colonnes = $this->remplacerGroupe($this->colonnes, ['payeur'], ListeInscriptions::MODES_NOM[$this->modeNom][2]);
        $this->colonnes = $this->remplacerGroupe($this->colonnes, ['adresse'], ListeInscriptions::MODES_ADRESSE[$this->modeAdresse][1]);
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

    /**
     * Paramètres du tableau : les colonnes de nom (ou d'adresse) affichées sont remplacées à la même place.
     */
    public function updatingModeNom(mixed $nouveau): void
    {
        if (! is_string($nouveau) || ! array_key_exists($nouveau, ListeInscriptions::MODES_NOM)) {
            return;
        }

        [, $ancienG, $ancienR] = ListeInscriptions::MODES_NOM[$this->modeNom] ?? ListeInscriptions::MODES_NOM['separe'];
        [, $nouveauG, $nouveauR] = ListeInscriptions::MODES_NOM[$nouveau];
        $this->colonnes = $this->remplacerGroupe($this->remplacerGroupe($this->colonnes, $ancienG, $nouveauG), $ancienR, $nouveauR);
        $this->trierNomParDefaut($ancienG, $nouveauG, $ancienR, $nouveauR);
    }

    public function updatingModeAdresse(mixed $nouveau): void
    {
        if (! is_string($nouveau) || ! array_key_exists($nouveau, ListeInscriptions::MODES_ADRESSE)) {
            return;
        }

        $ancien = (ListeInscriptions::MODES_ADRESSE[$this->modeAdresse] ?? ListeInscriptions::MODES_ADRESSE['separe'])[1];
        $nouvelles = ListeInscriptions::MODES_ADRESSE[$nouveau][1];
        $this->colonnes = $this->remplacerGroupe($this->colonnes, $ancien, $nouvelles);
        $this->trierNomParDefaut($ancien, $nouvelles);
    }

    public function basculerColonne(string $colonne): void
    {
        if (! array_key_exists($colonne, $this->disponibles())) {
            return;
        }

        if (in_array($colonne, $this->colonnes, true)) {
            $this->colonnes = array_values(array_diff($this->colonnes, [$colonne]));

            return;
        }

        // Une colonne ajoutée prend sa place habituelle : juste après la colonne affichée qui la précède
        // dans l'ordre par défaut (ex. « À facturer » après « Statut »), sinon au début.
        $ordre = array_keys(ListeInscriptions::COLONNES);
        $precedentes = array_slice($ordre, 0, (int) array_search($colonne, $ordre, true));
        $position = 0;

        foreach ($this->colonnes as $index => $affichee) {
            if (in_array($affichee, $precedentes, true)) {
                $position = $index + 1;
            }
        }

        array_splice($this->colonnes, $position, 0, [$colonne]);
    }

    public function trierPar(string $colonne): void
    {
        if (! array_key_exists($colonne, $this->disponibles())) {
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
        $this->filtreOuvert = array_key_exists($colonne, $this->disponibles()) ? $colonne : null;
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
        if (! array_key_exists($colonne, $this->disponibles())) {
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
        $this->colonnes = $this->colonnesParDefaut();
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

    /**
     * Changement du statut directement dans la liste. Seuls les changements permis sont acceptés
     * (Inscription::TRANSITIONS) ; passer à « Inscrit » met « À facturer » à « Oui - normal ».
     */
    public function changerStatut(int $inscriptionId, string $statut, ListeInscriptions $liste): void
    {
        $inscription = $liste->requete(auth()->user())->with('participant')->findOrFail($inscriptionId);
        $avant = $inscription->libelleStatut();

        if (! $inscription->peutPasserA($statut)) {
            $this->confirmation = null;
            $this->addError('liste', 'Ce changement de statut n’est pas permis pour '.$inscription->participant?->nomComplet().' ('.$avant.').');

            return;
        }

        $this->resetErrorBag('liste');
        $inscription->changerStatut($statut);

        if (! $inscription->isDirty()) {
            return;
        }

        $facturationChangee = $inscription->isDirty('a_facturer');
        $inscription->save();

        $this->confirmation = $inscription->participant?->nomComplet().' : '.$avant.' → '.$inscription->libelleStatut().'.'
            .($facturationChangee ? ' À facturer : '.$inscription->libelleFacturation().'.' : '');
    }

    /**
     * Changement de « À facturer » directement dans la liste. « Oui - spécial » rend l'info de facturation
     * modifiable dans sa colonne (affichée si elle était masquée) ; les autres choix la vident.
     */
    public function changerFacturation(int $inscriptionId, string $valeur, ListeInscriptions $liste): void
    {
        if (! array_key_exists($valeur, Inscription::FACTURATION)) {
            return;
        }

        $inscription = $liste->requete(auth()->user())->with('participant')->findOrFail($inscriptionId);
        $avant = $inscription->libelleFacturation();
        $inscription->a_facturer = $valeur;

        if ($valeur !== 'oui_special') {
            $inscription->info_facturation = null;
        }

        if (! $inscription->isDirty()) {
            return;
        }

        $inscription->save();
        $this->resetErrorBag('liste');
        $this->confirmation = $inscription->participant?->nomComplet().' : à facturer '.$avant.' → '.$inscription->libelleFacturation().'.';

        if ($valeur === 'oui_special') {
            $this->confirmation .= ' Indiquez le cas particulier dans la colonne « Info facturation ».';

            if (! in_array('info_facturation', $this->colonnes, true)) {
                $this->basculerColonne('info_facturation');
            }
        }
    }

    /**
     * Info de facturation saisie dans la liste : seulement pour une inscription « Oui - spécial ».
     */
    public function changerInfoFacturation(int $inscriptionId, string $texte, ListeInscriptions $liste): void
    {
        $inscription = $liste->requete(auth()->user())->with('participant')->findOrFail($inscriptionId);

        if ($inscription->a_facturer !== 'oui_special') {
            return;
        }

        $texte = trim($texte);

        if (mb_strlen($texte) > 255) {
            $this->confirmation = null;
            $this->addError('liste', 'L’info de facturation ne peut pas dépasser 255 caractères.');

            return;
        }

        $inscription->info_facturation = $texte === '' ? null : $texte;

        if ($inscription->isDirty()) {
            $inscription->save();
            $this->resetErrorBag('liste');
            $this->confirmation = $inscription->participant?->nomComplet().' : info facturation enregistrée.';
        }
    }

    /**
     * Modification en masse des lignes cochées (seulement celles que la personne a le droit de voir) :
     * « statut:inscrit » change le statut (seulement là où ce changement est permis, Inscription::TRANSITIONS),
     * « a_facturer:oui_normal » (non ou oui_normal ; « Oui - spécial » se règle fiche par fiche, avec son info
     * de facturation) change « À facturer » et efface l'info de facturation.
     * Chaque inscription est inscrite au journal. La sélection est gardée (ex. pour un export ensuite).
     */
    public function modifierEnMasse(ListeInscriptions $liste): void
    {
        $this->resetErrorBag('modificationEnMasse');
        [$champ, $valeur] = array_pad(explode(':', $this->modificationEnMasse, 2), 2, '');

        $valable = match ($champ) {
            'statut' => array_key_exists($valeur, Inscription::STATUTS),
            'a_facturer' => in_array($valeur, ['non', 'oui_normal'], true),
            default => false,
        };

        if (! $valable || $this->selection === []) {
            $this->addError('modificationEnMasse', 'Choisissez une modification et cochez au moins une ligne.');

            return;
        }

        $modifiees = 0;
        $refusees = 0;

        foreach ($liste->requete(auth()->user())->whereIn('id', $this->selection)->get() as $inscription) {
            if ($champ === 'statut') {
                if (! $inscription->peutPasserA($valeur)) {
                    $refusees++;

                    continue;
                }

                $inscription->changerStatut($valeur);
            } else {
                $inscription->fill(['a_facturer' => $valeur, 'info_facturation' => null]);
            }

            if ($inscription->isDirty()) {
                $inscription->save();
                $modifiees++;
            }
        }

        $ce = $champ === 'statut' ? 'au statut « '.Inscription::STATUTS[$valeur].' »' : '« À facturer : '.Inscription::FACTURATION[$valeur].' »';
        $this->modificationEnMasse = '';
        $this->confirmation = $modifiees.' inscription'.($modifiees > 1 ? 's' : '').' modifiée'.($modifiees > 1 ? 's' : '').' : '.$ce.'.'
            .($refusees > 0 ? ' '.$refusees.' non modifiée'.($refusees > 1 ? 's' : '').' : ce changement de statut n’est pas permis depuis leur statut actuel.' : '');
    }

    public function render(ListeInscriptions $liste): View
    {
        $this->nettoyer();
        session([ListeInscriptions::CLE_SESSION => [
            'colonnes' => $this->colonnes, 'filtres' => $this->filtres, 'choix' => $this->choix,
            'recherche' => $this->recherche, 'tri' => $this->tri, 'sens' => $this->sens, 'selection' => $this->selection,
            'mode_nom' => $this->modeNom, 'mode_adresse' => $this->modeAdresse,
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
            'libelles' => $this->disponibles(),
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
     * Colonnes proposées avec les paramètres actuels du tableau.
     *
     * @return array<string, string>
     */
    private function disponibles(): array
    {
        return ListeInscriptions::colonnesDisponibles($this->modeNom, $this->modeAdresse);
    }

    private function validerModes(): void
    {
        $this->modeNom = array_key_exists($this->modeNom, ListeInscriptions::MODES_NOM) ? $this->modeNom : 'separe';
        $this->modeAdresse = array_key_exists($this->modeAdresse, ListeInscriptions::MODES_ADRESSE) ? $this->modeAdresse : 'separe';
    }

    /**
     * @return array<int, string>
     */
    private function colonnesParDefaut(): array
    {
        $colonnes = $this->remplacerGroupe(self::VISIBLES_PAR_DEFAUT, ['prenom', 'nom'], ListeInscriptions::MODES_NOM[$this->modeNom][1]);
        $colonnes = $this->remplacerGroupe($colonnes, ['prenom_r', 'nom_r'], ListeInscriptions::MODES_NOM[$this->modeNom][2]);

        return $this->remplacerGroupe($colonnes, ListeInscriptions::MODES_ADRESSE['separe'][1], ListeInscriptions::MODES_ADRESSE[$this->modeAdresse][1]);
    }

    /**
     * Remplace les colonnes $anciennes affichées par $nouvelles, à la place de la première d'entre elles.
     * Si aucune n'est affichée, rien n'est ajouté.
     *
     * @param  array<int, string>  $colonnes
     * @param  array<int, string>  $anciennes
     * @param  array<int, string>  $nouvelles
     * @return array<int, string>
     */
    private function remplacerGroupe(array $colonnes, array $anciennes, array $nouvelles): array
    {
        $colonnes = array_values($colonnes);
        $positions = array_keys(array_intersect($colonnes, $anciennes));

        if ($positions === [] || $anciennes === $nouvelles) {
            return $colonnes;
        }

        $sans = array_values(array_diff($colonnes, $anciennes, $nouvelles));
        $place = count(array_diff(array_slice($colonnes, 0, $positions[0]), $anciennes, $nouvelles));
        array_splice($sans, $place, 0, $nouvelles);

        return $sans;
    }

    /**
     * Si le tableau était trié sur une colonne remplacée, le tri passe sur la première nouvelle colonne.
     *
     * @param  array<int, string>  ...$groupes  paires (anciennes, nouvelles)
     */
    private function trierNomParDefaut(array ...$groupes): void
    {
        foreach (array_chunk($groupes, 2) as [$anciennes, $nouvelles]) {
            if (in_array($this->tri, $anciennes, true)) {
                $this->tri = $nouvelles[0];
            }
        }
    }

    /**
     * Garde uniquement des valeurs connues (les propriétés publiques peuvent être modifiées par le navigateur).
     */
    private function nettoyer(): void
    {
        $this->validerModes();
        $disponibles = $this->disponibles();
        $this->colonnes = array_values(array_intersect(array_unique(array_map('strval', $this->colonnes)), array_keys($disponibles)));
        $this->filtres = array_map(fn ($texte) => mb_substr((string) $texte, 0, 100), array_intersect_key($this->filtres, $disponibles));
        // Chaque filtre est une liste de valeurs (texte). Une valeur non-texte (ex. « true ») est écartée.
        $this->choix = array_filter(array_map(
            fn ($valeurs) => array_values(array_unique(array_map(fn ($v) => mb_substr($v, 0, 200), array_filter((array) $valeurs, 'is_string')))),
            array_intersect_key($this->choix, $disponibles),
        ), fn ($valeurs) => $valeurs !== []);
        $this->filtreOuvert = array_key_exists((string) $this->filtreOuvert, $disponibles) ? $this->filtreOuvert : null;

        // La liste ouverte doit exister (même vide) : sinon les cases à cocher seraient liées à une seule valeur oui/non
        // et se cocheraient toutes ensemble.
        if ($this->filtreOuvert !== null) {
            $this->choix[$this->filtreOuvert] ??= [];
        }
        $this->tri = array_key_exists($this->tri, $disponibles) ? $this->tri : 'date';
        $this->sens = $this->sens === 'asc' ? 'asc' : 'desc';
        $this->recherche = mb_substr($this->recherche, 0, 100);
        $this->selection = array_values(array_unique(array_filter(array_map('intval', $this->selection))));
    }
}
