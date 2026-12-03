<?php

namespace App\Livewire\Cours;

use App\Livewire\Concerns\TrieParGlisser;
use App\Models\Cours;
use App\Models\Groupe;
use App\Models\Inscription;
use App\Models\LigneDecompte;
use App\Models\Salle;
use App\Models\SessionCours;
use App\Models\User;
use App\Services\MediasGroupe;
use App\Support\NettoyeurHtml;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Gestion des groupes, cours et sessions (comité et administrateur), sous forme d'arbre dépliable :
 * groupe → cours → sessions.
 */
#[Title('Groupes')]
class GestionCours extends Component
{
    use TrieParGlisser, WithFileUploads;

    /** Élément en cours de modification : « groupe », « cours » ou « session » (null = pas de fenêtre ouverte). */
    #[Locked]
    public ?string $type = null;

    /** Identifiant de l'élément modifié (0 = nouveau). */
    #[Locked]
    public int $editionId = 0;

    /** Groupe (pour un nouveau cours) ou cours (pour une nouvelle session) parent. */
    #[Locked]
    public ?int $parentId = null;

    /** @var array<string, mixed> */
    public array $donnees = [];

    /** Logo du groupe à importer (PNG ou JPEG). */
    public ?TemporaryUploadedFile $logoGroupe = null;

    public bool $retirerLogo = false;

    /** Délai entre deux photos du diaporama (secondes). */
    public int $delaiDiaporama = 5;

    /** @var array<int, string> photos du groupe déjà enregistrées et gardées, dans l'ordre */
    public array $photosGroupe = [];

    /** @var array<int, TemporaryUploadedFile> */
    public array $nouvellesPhotosGroupe = [];

    public ?int $moniteurAAjouter = null;

    public ?int $aideAAjouter = null;

    public ?string $confirmation = null;

    public function mount(): void
    {
        $this->authorize('gerer-cours');
    }

    public function nouveauGroupe(): void
    {
        $this->ouvrir('groupe', 0, null, [
            'nom' => '', 'categorie' => 'jeunesse', 'description' => '', 'age' => '', 'prerequis' => '',
            'concours' => '', 'prix' => '', 'infos_tarif' => '', 'visible' => true,
        ]);
    }

    public function modifierGroupe(int $id): void
    {
        $groupe = Groupe::findOrFail($id);

        $this->ouvrir('groupe', $groupe->id, null, [
            'nom' => $groupe->nom, 'categorie' => (string) ($groupe->categorie ?? 'jeunesse'),
            'description' => (string) $groupe->description, 'age' => (string) $groupe->age,
            'prerequis' => (string) $groupe->prerequis, 'concours' => (string) $groupe->concours,
            'prix' => $groupe->prix === null ? '' : (string) (float) $groupe->prix,
            'infos_tarif' => (string) $groupe->infos_tarif, 'visible' => $groupe->visible,
        ]);

        $this->photosGroupe = $groupe->photos ?? [];
        $this->delaiDiaporama = $groupe->delai_diaporama ?? 5;
    }

    public function nouveauCours(int $groupeId): void
    {
        $groupe = Groupe::findOrFail($groupeId);

        $this->ouvrir('cours', 0, $groupe->id, [
            'nom' => '', 'jour' => '', 'heure_debut' => '', 'heure_fin' => '', 'salles' => [],
            'moniteurs' => [], 'principaux' => [], 'aides' => [], 'remarque' => '', 'actif' => true,
        ]);
    }

    public function modifierCours(int $id): void
    {
        $cours = Cours::findOrFail($id);

        $this->ouvrir('cours', $cours->id, $cours->groupe_id, [
            'nom' => (string) $cours->nom, 'jour' => (string) ($cours->jour ?? ''),
            'heure_debut' => substr((string) $cours->heure_debut, 0, 5), 'heure_fin' => substr((string) $cours->heure_fin, 0, 5),
            'salles' => $cours->idsSalles(), 'moniteurs' => $cours->idsMoniteurs(), 'principaux' => $cours->idsMoniteursPrincipaux(),
            'aides' => $cours->idsAides(), 'remarque' => (string) $cours->remarque, 'actif' => $cours->actif,
        ]);
    }

    public function nouvelleSession(int $coursId): void
    {
        $cours = Cours::findOrFail($coursId);

        $this->ouvrir('session', 0, $cours->id, [
            'jour' => '', 'heure_debut' => '', 'heure_fin' => '', 'salles' => [], 'moniteurs' => [], 'principaux' => [], 'aides' => [], 'remarque' => '',
        ]);
    }

    public function modifierSession(int $id): void
    {
        $session = SessionCours::findOrFail($id);

        $this->ouvrir('session', $session->id, $session->cours_id, [
            'jour' => (string) $session->jour,
            'heure_debut' => substr((string) $session->heure_debut, 0, 5), 'heure_fin' => substr((string) $session->heure_fin, 0, 5),
            'salles' => $session->idsSalles(), 'moniteurs' => $session->idsMoniteurs(), 'principaux' => $session->idsMoniteursPrincipaux(), 'aides' => $session->idsAides(), 'remarque' => (string) $session->remarque,
        ]);
    }

    public function updatedNouvellesPhotosGroupe(): void
    {
        $this->validateOnly('nouvellesPhotosGroupe.*', ['nouvellesPhotosGroupe.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:15360']]);
    }

    public function updatedLogoGroupe(): void
    {
        $this->retirerLogo = false;
        $this->validateOnly('logoGroupe', ['logoGroupe' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120']]);
    }

    public function retirerPhotoGroupe(int $index): void
    {
        unset($this->photosGroupe[$index]);
        $this->photosGroupe = array_values($this->photosGroupe);
    }

    public function retirerNouvellePhotoGroupe(int $index): void
    {
        unset($this->nouvellesPhotosGroupe[$index]);
        $this->nouvellesPhotosGroupe = array_values($this->nouvellesPhotosGroupe);
    }

    /**
     * Glisser-déposer d'une photo déjà enregistrée : elle prend la place indiquée (0 = première).
     */
    public function trierPhotosGroupe(string $nom, int $position): void
    {
        $photos = array_values(array_filter($this->photosGroupe, fn ($p) => $p !== $nom));

        if (count($photos) === count($this->photosGroupe)) {
            return;
        }

        array_splice($photos, max(0, min($position, count($photos))), 0, [$nom]);
        $this->photosGroupe = $photos;
    }

    /**
     * Déplace une photo déjà enregistrée vers la gauche (-1) ou la droite (+1) ; la première s'affiche en premier.
     */
    public function deplacerPhotoGroupe(int $index, int $sens): void
    {
        $cible = $index + ($sens < 0 ? -1 : 1);

        if (isset($this->photosGroupe[$index], $this->photosGroupe[$cible])) {
            [$this->photosGroupe[$index], $this->photosGroupe[$cible]] = [$this->photosGroupe[$cible], $this->photosGroupe[$index]];
        }
    }

    public function fermer(): void
    {
        $this->reset('type', 'editionId', 'parentId', 'donnees', 'moniteurAAjouter', 'aideAAjouter', 'sallesRefusees', 'logoGroupe', 'retirerLogo', 'photosGroupe', 'nouvellesPhotosGroupe');
        $this->resetValidation();
    }

    public function ajouterMoniteur(): void
    {
        $id = (int) $this->moniteurAAjouter;
        $moniteurs = $this->donnees['moniteurs'] ?? [];

        if ($id > 0 && ! in_array($id, $moniteurs, true) && $this->moniteursPossibles()->contains('id', $id)) {
            $moniteurs[] = $id;

            // Le premier moniteur ajouté est coché « Principal » d'office.
            if (($this->donnees['principaux'] ?? []) === []) {
                $this->donnees['principaux'] = [$id];
            }
        }

        $this->donnees['moniteurs'] = array_values($moniteurs);
        $this->moniteurAAjouter = null;
    }

    /**
     * Salle(s) cochée(s) en dernier, refusée(s) car d'un autre bâtiment : une fenêtre « OK » s'affiche,
     * et OK les décoche.
     *
     * @var array<int, int>
     */
    #[Locked]
    public array $sallesRefusees = [];

    /** Salles cochées avant le dernier clic (le temps de la requête). @var array<int, int> */
    private array $sallesAvant = [];

    public function updatingDonnees(mixed $valeur, string $cle): void
    {
        if ($cle === 'salles' || str_starts_with($cle, 'salles.')) {
            $this->sallesAvant = array_map('intval', (array) ($this->donnees['salles'] ?? []));
        }
    }

    /**
     * Cases à cocher des salles : contrôle immédiat, les salles doivent être dans un seul bâtiment.
     */
    public function updatedDonnees(mixed $valeur, string $cle): void
    {
        if ($cle !== 'salles' && ! str_starts_with($cle, 'salles.')) {
            return;
        }

        $salles = array_values(array_unique(array_map('intval', array_filter((array) ($this->donnees['salles'] ?? []), fn ($id) => $id !== '' && $id !== null))));
        $this->donnees['salles'] = $salles;
        $this->resetValidation(['donnees.salles', 'donnees.salles.*']);

        if (Salle::whereKey($salles)->distinct()->count('batiment_id') > 1) {
            $this->sallesRefusees = array_values(array_diff($salles, $this->sallesAvant)) ?: [end($salles)];
        }
    }

    /**
     * « OK » dans la fenêtre de refus : décoche la ou les salles cochées en dernier.
     */
    public function confirmerRefusSalles(): void
    {
        $this->donnees['salles'] = array_values(array_diff(array_map('intval', $this->donnees['salles'] ?? []), $this->sallesRefusees));
        $this->sallesRefusees = [];
    }

    /**
     * Glisser-déposer d'un moniteur : il prend la place indiquée (0 = premier). L'ordre est celui de la page publique.
     */
    public function trierMoniteurs(int $id, int $position): void
    {
        $this->donnees['moniteurs'] = array_map('intval', $this->placerDansListe($this->donnees['moniteurs'] ?? [], $id, $position));
    }

    /**
     * Monte (-1) ou descend (+1) un moniteur dans la liste.
     */
    public function deplacerMoniteur(int $index, int $sens): void
    {
        $moniteurs = $this->donnees['moniteurs'] ?? [];
        $cible = $index + ($sens < 0 ? -1 : 1);

        if (isset($moniteurs[$index], $moniteurs[$cible])) {
            [$moniteurs[$index], $moniteurs[$cible]] = [$moniteurs[$cible], $moniteurs[$index]];
            $this->donnees['moniteurs'] = array_values($moniteurs);
        }
    }

    /**
     * Ajoute un aide-moniteur (une personne déjà moniteur de ce cours n'est pas proposée).
     */
    public function ajouterAide(): void
    {
        $id = (int) $this->aideAAjouter;
        $aides = array_map('intval', $this->donnees['aides'] ?? []);

        if ($id > 0 && ! in_array($id, $aides, true) && ! in_array($id, array_map('intval', $this->donnees['moniteurs'] ?? []), true)
            && $this->moniteursPossibles()->contains('id', $id)) {
            $aides[] = $id;
        }

        $this->donnees['aides'] = array_values($aides);
        $this->aideAAjouter = null;
    }

    public function retirerAide(int $index): void
    {
        $aides = $this->donnees['aides'] ?? [];
        unset($aides[$index]);
        $this->donnees['aides'] = array_values($aides);
    }

    public function retirerMoniteur(int $index): void
    {
        $moniteurs = $this->donnees['moniteurs'] ?? [];
        $retire = (int) ($moniteurs[$index] ?? 0);
        unset($moniteurs[$index]);
        $this->donnees['moniteurs'] = array_values($moniteurs);
        $this->donnees['principaux'] = array_values(array_diff(array_map('intval', $this->donnees['principaux'] ?? []), [$retire]));
    }

    public function enregistrer(): void
    {
        $this->authorize('gerer-cours');

        match ($this->type) {
            'groupe' => $this->enregistrerGroupe(),
            'cours' => $this->enregistrerCours(),
            'session' => $this->enregistrerSession(),
            default => null,
        };
    }

    /**
     * Monte (-1) ou descend (+1) un groupe, un cours ou une session parmi ses voisins.
     */
    public function deplacer(string $type, int $id, int $sens): void
    {
        $this->authorize('gerer-cours');

        $voisins = match ($type) {
            'groupe' => Groupe::dansLOrdre()->get(),
            'cours' => Cours::where('groupe_id', Cours::findOrFail($id)->groupe_id)->orderBy('ordre')->orderBy('id')->get(),
            'session' => SessionCours::where('cours_id', SessionCours::findOrFail($id)->cours_id)->orderBy('ordre')->orderBy('id')->get(),
            default => abort(404),
        };

        $ids = $voisins->pluck('id')->all();
        $position = array_search($id, $ids, true);
        $cible = $position === false ? false : $position + ($sens < 0 ? -1 : 1);

        if ($position === false || $cible < 0 || $cible >= count($ids)) {
            return;
        }

        [$ids[$position], $ids[$cible]] = [$ids[$cible], $ids[$position]];
        $parId = $voisins->keyBy('id');

        DB::transaction(function () use ($ids, $parId): void {
            foreach ($ids as $rang => $identifiant) {
                $element = $parId[$identifiant];

                if ($element->ordre !== $rang + 1) {
                    $element->forceFill(['ordre' => $rang + 1])->save();
                }
            }
        });
    }

    public function supprimer(string $type, int $id): void
    {
        $this->authorize('gerer-cours');
        $this->confirmation = null;

        if ($type === 'groupe') {
            $groupe = Groupe::withCount('cours')->findOrFail($id);

            if ($groupe->cours_count > 0) {
                $this->confirmation = 'Supprimez d’abord les cours du groupe « '.$groupe->nom.' ».';

                return;
            }

            // Jamais de données orphelines : un groupe cité dans des notes de frais se masque, il ne se supprime pas.
            $notes = LigneDecompte::where('groupe_id', $groupe->id)->count();
            if ($notes > 0) {
                $this->confirmation = 'Le groupe « '.$groupe->nom.' » est cité dans '.$notes.' ligne(s) de notes de frais : il ne peut pas être supprimé. Décochez plutôt « Affiché » pour le masquer.';

                return;
            }

            $groupe->delete();
            $this->confirmation = 'Le groupe « '.$groupe->nom.' » a été supprimé (il peut être restauré depuis le journal).';
        } elseif ($type === 'cours') {
            $cours = Cours::withCount('sessions')->findOrFail($id);

            if ($cours->sessions_count > 0) {
                $this->confirmation = 'Supprimez d’abord les sessions du cours « '.$cours->libelle().' ».';

                return;
            }

            // Jamais de données orphelines : un cours qui a des inscriptions (même anciennes) devient inactif.
            $inscriptions = Inscription::where('cours_id', $cours->id)->count();
            if ($inscriptions > 0) {
                $this->confirmation = 'Le cours « '.$cours->libelle().' » a '.$inscriptions.' inscription(s) : il ne peut pas être supprimé. Décochez plutôt « Actif » pour le rendre inactif.';

                return;
            }

            $cours->delete();
            $this->confirmation = 'Le cours « '.$cours->libelle().' » a été supprimé (il peut être restauré depuis le journal).';
        } elseif ($type === 'session') {
            $session = SessionCours::findOrFail($id);
            $session->delete();
            $this->confirmation = 'La session « '.$session->libelleHoraire().' » a été supprimée (elle peut être restaurée depuis le journal).';
        }
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'donnees.nom' => 'nom', 'donnees.categorie' => 'catégorie',
            'donnees.age' => 'âge', 'donnees.prerequis' => 'prérequis', 'donnees.concours' => 'concours',
            'donnees.prix' => 'prix', 'donnees.infos_tarif' => 'informations du tarif', 'donnees.jour' => 'jour',
            'donnees.heure_debut' => 'heure de début', 'donnees.heure_fin' => 'heure de fin', 'donnees.salles' => 'salles', 'donnees.salles.*' => 'salle',
            'donnees.remarque' => 'remarque', 'donnees.description' => 'description',
        ];
    }

    private function enregistrerGroupe(): void
    {
        $this->validate([
            'donnees.nom' => ['required', 'string', 'max:150'],
            'donnees.categorie' => ['required', Rule::in(array_keys(Groupe::CATEGORIES))],
            'donnees.description' => ['nullable', 'string', 'max:50000'],
            'donnees.age' => ['nullable', 'string', 'max:5000'],
            'donnees.prerequis' => ['nullable', 'string', 'max:5000'],
            'donnees.concours' => ['nullable', 'string', 'max:10000'],
            'donnees.prix' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'donnees.infos_tarif' => ['nullable', 'string', 'max:10000'],
            'donnees.visible' => ['boolean'],
            'logoGroupe' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'delaiDiaporama' => ['required', 'integer', 'between:'.Groupe::DELAI_MIN.','.Groupe::DELAI_MAX],
            'nouvellesPhotosGroupe' => ['array', 'max:'.Groupe::PHOTOS_MAX],
            'nouvellesPhotosGroupe.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:15360'],
        ]);

        $d = $this->donnees;
        $groupe = $this->editionId ? Groupe::findOrFail($this->editionId) : new Groupe;
        $description = (string) ($d['description'] ?? '');

        $groupe->fill([
            'nom' => trim($d['nom']),
            'categorie' => $d['categorie'],
            'description' => NettoyeurHtml::estVide($description) ? null : NettoyeurHtml::nettoyer($description),
            'age' => $this->texteRiche($d['age'] ?? null),
            'prerequis' => $this->texteRiche($d['prerequis'] ?? null),
            'concours' => $this->texteRiche($d['concours'] ?? null),
            'prix' => ($d['prix'] ?? '') === '' ? null : $d['prix'],
            'infos_tarif' => $this->texteRiche($d['infos_tarif'] ?? null),
            'visible' => (bool) ($d['visible'] ?? true),
        ]);

        if (! $groupe->exists) {
            // Adresse de la page créée à partir du nom, puis gardée telle quelle (les liens ne cassent pas si le nom change).
            $groupe->slug = Groupe::slugLibre($groupe->nom);
            $groupe->forceFill(['ordre' => (int) Groupe::max('ordre') + 1]);
        }

        // Seules les photos déjà attachées à CE groupe peuvent être conservées.
        $photosExistantes = $groupe->photos ?? [];
        $photosGardees = array_values(array_filter($this->photosGroupe, fn ($nom) => in_array($nom, $photosExistantes, true)));

        if (count($photosGardees) + count($this->nouvellesPhotosGroupe) > Groupe::PHOTOS_MAX) {
            throw ValidationException::withMessages(['nouvellesPhotosGroupe' => 'Au maximum '.Groupe::PHOTOS_MAX.' photos par groupe.']);
        }

        $medias = app(MediasGroupe::class);

        DB::transaction(function () use ($groupe, $medias, $photosExistantes, $photosGardees): void {
            $groupe->save();

            foreach (array_diff($photosExistantes, $photosGardees) as $photoRetiree) {
                $medias->supprimerPhoto($groupe, $photoRetiree);
            }

            foreach ($this->nouvellesPhotosGroupe as $fichier) {
                $photosGardees[] = $medias->enregistrerPhoto($groupe, $fichier->getRealPath());
            }

            $groupe->photos = $photosGardees === [] ? null : $photosGardees;
            $groupe->delai_diaporama = $this->delaiDiaporama;

            if ($this->logoGroupe !== null) {
                $groupe->logo = $medias->enregistrerLogo($groupe, $this->logoGroupe);
            } elseif ($this->retirerLogo) {
                $medias->supprimerLogo($groupe);
                $groupe->logo = null;
            }

            $groupe->save();
            $groupe->journaliserFichiersEnAttente();
        });

        $this->terminer('Le groupe « '.$groupe->nom.' » a été enregistré.');
    }

    private function enregistrerCours(): void
    {
        $this->validate($this->reglesHoraire(obligatoire: false) + [
            'donnees.nom' => ['nullable', 'string', 'max:150'],
            'donnees.actif' => ['boolean'],
        ]);

        $d = $this->donnees;
        $cours = $this->editionId ? Cours::findOrFail($this->editionId) : new Cours(['groupe_id' => Groupe::findOrFail($this->parentId)->id]);

        $valeurs = $this->valeursHoraire($d);

        // Un cours avec des sessions n'a pas d'horaire propre (ils sont dans les sessions).
        if ($cours->exists && $cours->sessions()->exists()) {
            $valeurs = array_merge($valeurs, ['jour' => null, 'heure_debut' => null, 'heure_fin' => null]);
        }

        $cours->fill($valeurs + [
            'nom' => $this->texteOuNull($d['nom'] ?? null),
            'actif' => (bool) ($d['actif'] ?? true),
        ]);

        if (! $cours->exists) {
            $cours->forceFill(['ordre' => (int) Cours::where('groupe_id', $cours->groupe_id)->max('ordre') + 1]);
        }

        $cours->save();
        $this->terminer('Le cours « '.$cours->libelle().' » a été enregistré.');
    }

    private function enregistrerSession(): void
    {
        $this->validate($this->reglesHoraire(obligatoire: true));

        $session = $this->editionId ? SessionCours::findOrFail($this->editionId) : new SessionCours(['cours_id' => Cours::findOrFail($this->parentId)->id]);
        $session->fill($this->valeursHoraire($this->donnees));

        if (! $session->exists) {
            $session->forceFill(['ordre' => (int) SessionCours::where('cours_id', $session->cours_id)->max('ordre') + 1]);
        }

        $session->save();

        // Dès qu'un cours a des sessions, son propre horaire n'est plus utilisé : on le vide.
        $cours = $session->cours;

        if ($cours->jour !== null || $cours->heure_debut !== null || $cours->heure_fin !== null) {
            $cours->forceFill(['jour' => null, 'heure_debut' => null, 'heure_fin' => null])->save();
        }

        $this->terminer('La session « '.$session->libelleHoraire().' » a été enregistrée.');
    }

    /**
     * Jour et heures : obligatoires pour une session ; pour un cours, tout ou rien (un cours avec sessions n'en a pas).
     *
     * @return array<string, array<int, mixed>>
     */
    private function reglesHoraire(bool $obligatoire): array
    {
        $requis = $obligatoire ? 'required' : 'required_with:donnees.jour,donnees.heure_debut,donnees.heure_fin';

        return [
            'donnees.jour' => [$requis, 'nullable', 'integer', 'between:1,7'],
            'donnees.heure_debut' => [$requis, 'nullable', 'date_format:H:i'],
            'donnees.heure_fin' => [$requis, 'nullable', 'date_format:H:i', 'after:donnees.heure_debut'],
            'donnees.salles' => ['array', 'max:6', function (string $attribut, mixed $valeur, \Closure $echec): void {
                if (is_array($valeur) && Salle::whereKey($valeur)->distinct()->count('batiment_id') > 1) {
                    $echec('Les salles d’un cours doivent être dans le même bâtiment.');
                }
            }],
            'donnees.salles.*' => ['integer', 'distinct', 'exists:salles,id'],
            'donnees.moniteurs' => ['array', 'max:10'],
            'donnees.moniteurs.*' => ['integer', 'distinct', 'exists:users,id'],
            'donnees.principaux' => ['array'],
            'donnees.principaux.*' => ['integer', Rule::in(array_map('intval', $this->donnees['moniteurs'] ?? []))],
            'donnees.aides' => ['array', 'max:10'],
            'donnees.aides.*' => ['integer', 'distinct', 'exists:users,id', Rule::notIn(array_map('intval', $this->donnees['moniteurs'] ?? []))],
            'donnees.remarque' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function valeursHoraire(array $d): array
    {
        return [
            'jour' => ($d['jour'] ?? '') === '' ? null : (int) $d['jour'],
            'heure_debut' => $this->texteOuNull($d['heure_debut'] ?? null),
            'heure_fin' => $this->texteOuNull($d['heure_fin'] ?? null),
            'salles' => array_values(array_map('intval', $d['salles'] ?? [])),
            'moniteurs' => array_values(array_map('intval', $d['moniteurs'] ?? [])),
            'moniteurs_principaux' => array_values(array_intersect(array_map('intval', $d['principaux'] ?? []), array_map('intval', $d['moniteurs'] ?? []))),
            'aides' => array_values(array_diff(array_map('intval', $d['aides'] ?? []), array_map('intval', $d['moniteurs'] ?? []))),
            'remarque' => $this->texteRiche($d['remarque'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function ouvrir(string $type, int $id, ?int $parentId, array $donnees): void
    {
        $this->authorize('gerer-cours');
        $this->resetValidation();
        $this->confirmation = null;
        $this->type = $type;
        $this->editionId = $id;
        $this->parentId = $parentId;
        $this->donnees = $donnees;
        $this->moniteurAAjouter = null;
        $this->aideAAjouter = null;
        $this->reset('logoGroupe', 'retirerLogo', 'photosGroupe', 'nouvellesPhotosGroupe', 'delaiDiaporama');
    }

    private function terminer(string $message): void
    {
        $this->fermer();
        $this->confirmation = $message;
    }

    /**
     * Texte de l'éditeur, nettoyé (liste blanche de balises) ; null s'il est vide.
     */
    private function texteRiche(mixed $valeur): ?string
    {
        $html = (string) $valeur;

        return NettoyeurHtml::estVide($html) ? null : NettoyeurHtml::nettoyer($html);
    }

    private function texteOuNull(mixed $valeur): ?string
    {
        $texte = trim((string) $valeur);

        return $texte === '' ? null : $texte;
    }

    /**
     * Membres proposés comme moniteurs d'un cours (tous les membres, les anciens membres exceptés).
     *
     * @return Collection<int, User>
     */
    private function moniteursPossibles(): Collection
    {
        return User::where(fn ($q) => $q->whereNull('date_sortie')->orWhere('date_sortie', '>', now()))
            ->orderBy('nom')->orderBy('prenom')->get();
    }

    public function render(): View
    {
        $groupes = Groupe::dansLOrdre()->with(['cours.sessions'])->get();

        $idsMoniteurs = $groupes->flatMap(fn (Groupe $g) => $g->cours->flatMap(
            fn (Cours $c) => array_merge($c->idsMoniteurs(), $c->idsAides(), $c->sessions->flatMap(fn (SessionCours $s) => [...$s->idsMoniteurs(), ...$s->idsAides()])->all())
        ))->merge($this->donnees['moniteurs'] ?? [])->merge($this->donnees['aides'] ?? [])->unique()->all();

        $parent = match ($this->type) {
            'cours' => Groupe::find($this->parentId),
            'session' => Cours::find($this->parentId),
            default => null,
        };

        return view('livewire.cours.gestion-cours', [
            'groupes' => $groupes,
            'membres' => User::whereIn('id', $idsMoniteurs)->get(),
            'moniteursPossibles' => $this->moniteursPossibles(),
            'salles' => Salle::with('batiment')->get()->sortBy(fn (Salle $s) => [$s->batiment?->nom, $s->ordre, $s->nom])->values(),
            'parent' => $parent instanceof Model ? $parent : null,
            'groupeEdite' => $this->type === 'groupe' && $this->editionId ? Groupe::find($this->editionId) : null,
            'nombreSessions' => $this->type === 'cours' && $this->editionId ? SessionCours::where('cours_id', $this->editionId)->count() : 0,
        ]);
    }
}
