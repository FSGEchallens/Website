<?php

namespace App\Livewire\Espace;

use App\Enums\Role;
use App\Models\DocumentMembre;
use App\Support\NettoyeurHtml;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * « Informations à télécharger » : liste visible par tous les membres connectés ;
 * le comité et l'administrateur ajoutent, modifient et suppriment (titre, descriptif, lien, PDF).
 */
#[Title('Informations à télécharger')]
class InformationsATelecharger extends Component
{
    use WithFileUploads;

    /** Rubrique affichée (« informations » ; « aide » pour la page Aide). */
    #[Locked]
    public string $rubrique = 'informations';

    /** null = pas de fenêtre ; 0 = nouvelle information ; sinon identifiant de celle modifiée. */
    #[Locked]
    public ?int $edition = null;

    public string $titre = '';

    public string $description = '';

    public string $lien = '';

    /** Niveau minimal pour voir le document. */
    public string $role_minimal = 'membre';

    public ?TemporaryUploadedFile $fichier = null;

    public bool $retirerFichier = false;

    public ?string $confirmation = null;

    public function ajouter(): void
    {
        $this->authorize('gerer-contenu');
        $this->viderFormulaire();
        $this->edition = 0;
    }

    public function modifier(int $id): void
    {
        $this->authorize('gerer-contenu');
        $document = DocumentMembre::deLaRubrique($this->rubrique)->findOrFail($id);

        $this->viderFormulaire();
        $this->edition = $document->id;
        $this->role_minimal = $document->roleMinimal()->value;
        $this->titre = $document->titre;
        $this->description = (string) $document->description;
        $this->lien = (string) $document->lien;
    }

    public function annuler(): void
    {
        $this->viderFormulaire();
    }

    public function updatedFichier(): void
    {
        $this->retirerFichier = false;
        $this->validateOnly('fichier', ['fichier' => $this->regleFichier()]);
    }

    public function enregistrer(): void
    {
        $this->authorize('gerer-contenu');

        $this->validate([
            'titre' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:20000'],
            'lien' => ['nullable', 'url:http,https', 'max:2000'],
            'fichier' => $this->regleFichier(),
            'role_minimal' => ['required', Rule::in(array_keys(self::niveaux()))],
        ], [], ['lien' => 'lien', 'fichier' => 'fichier PDF', 'role_minimal' => 'visible par']);

        $document = $this->edition ? DocumentMembre::deLaRubrique($this->rubrique)->findOrFail($this->edition) : new DocumentMembre;

        // Un vrai PDF commence par « %PDF- ».
        if ($this->fichier !== null && ! str_starts_with((string) file_get_contents($this->fichier->getRealPath(), length: 5), '%PDF-')) {
            throw ValidationException::withMessages(['fichier' => 'Ce fichier n’est pas un PDF valide.']);
        }

        DB::transaction(function () use ($document): void {
            $document->fill([
                'titre' => trim($this->titre),
                'description' => NettoyeurHtml::estVide($this->description) ? null : NettoyeurHtml::nettoyer($this->description),
                'lien' => trim($this->lien) ?: null,
                'role_minimal' => $this->role_minimal,
            ]);
            if (! $document->exists) {
                // Une nouvelle information se place en haut de la liste.
                $document->forceFill(['rubrique' => $this->rubrique, 'ordre' => (int) DocumentMembre::deLaRubrique($this->rubrique)->min('ordre') - 1]);
            }

            $document->save();

            if ($this->fichier !== null || ($this->retirerFichier && $document->fichier !== null)) {
                $this->supprimerFichier($document);
            }

            if ($this->fichier !== null) {
                $nom = 'document-'.$document->id.'-'.(Str::slug(Str::limit($document->titre, 40, '')) ?: 'pdf').'-'.Str::lower(Str::random(6)).'.pdf';
                Storage::disk(DocumentMembre::DISQUE)->put(DocumentMembre::DOSSIER.'/'.$nom, (string) file_get_contents($this->fichier->getRealPath()));
                $document->forceFill(['fichier' => $nom, 'nom_fichier' => Str::limit($this->fichier->getClientOriginalName(), 250, '')]);
            } elseif ($this->retirerFichier) {
                $document->forceFill(['fichier' => null, 'nom_fichier' => null]);
            }

            $document->save();
            $document->journaliserFichiersEnAttente();
        });

        $titre = $document->titre;
        $this->viderFormulaire();
        $this->confirmation = '« '.$titre.' » a été enregistré.';
    }

    /**
     * Monte (-1) ou descend (+1) une information dans la liste.
     */
    public function deplacer(int $id, int $sens): void
    {
        $this->authorize('gerer-contenu');

        $documents = DocumentMembre::deLaRubrique($this->rubrique)->dansLOrdre()->get();
        $ids = $documents->pluck('id')->all();
        $position = array_search($id, $ids, true);
        $cible = $position === false ? false : $position + ($sens < 0 ? -1 : 1);

        if ($position === false || $cible < 0 || $cible >= count($ids)) {
            return;
        }

        [$ids[$position], $ids[$cible]] = [$ids[$cible], $ids[$position]];
        $parId = $documents->keyBy('id');

        DB::transaction(function () use ($ids, $parId): void {
            foreach ($ids as $rang => $identifiant) {
                if ($parId[$identifiant]->ordre !== $rang + 1) {
                    $parId[$identifiant]->forceFill(['ordre' => $rang + 1])->save();
                }
            }
        });

        $this->confirmation = null;
    }

    public function supprimer(int $id): void
    {
        $this->authorize('gerer-contenu');
        $document = DocumentMembre::deLaRubrique($this->rubrique)->findOrFail($id);

        $this->supprimerFichier($document);
        $document->delete();
        $this->confirmation = '« '.$document->titre.' » a été supprimé (il peut être restauré depuis le journal).';
    }

    /**
     * L'ancien PDF est archivé dans le journal (restaurable) avant d'être supprimé.
     */
    private function supprimerFichier(DocumentMembre $document): void
    {
        $chemin = $document->cheminFichier();

        if ($chemin !== null) {
            $document->archiverFichier('fichier', DocumentMembre::DISQUE, $chemin);
            Storage::disk(DocumentMembre::DISQUE)->delete($chemin);
        }
    }

    /**
     * @return array<int, string>
     */
    private function regleFichier(): array
    {
        return ['nullable', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:20480'];
    }

    private function viderFormulaire(): void
    {
        $this->reset('edition', 'titre', 'description', 'lien', 'role_minimal', 'fichier', 'retirerFichier', 'confirmation');
        $this->resetValidation();
    }

    /**
     * Choix « Visible par » : niveau minimal (chaque niveau voit aussi ce qui est destiné aux niveaux inférieurs).
     *
     * @return array<string, string>
     */
    public static function niveaux(): array
    {
        return [
            Role::Membre->value => 'Tous les membres',
            Role::Moniteur->value => 'Moniteurs, comité et administrateur',
            Role::Comite->value => 'Comité et administrateur',
            Role::Administrateur->value => 'Administrateur seulement',
        ];
    }

    public function render(): View
    {
        $user = auth()->user();
        $gestion = $user->can('gerer-contenu');

        return view('livewire.espace.informations-a-telecharger', [
            'titrePage' => DocumentMembre::RUBRIQUES[$this->rubrique] ?? 'Informations à télécharger',
            // Le comité voit tout pour le gérer (avec la mention « Visible par ») ; les autres, ce qui les concerne.
            'documents' => DocumentMembre::deLaRubrique($this->rubrique)->dansLOrdre()->get()
                ->filter(fn (DocumentMembre $d) => $gestion || $d->estVisiblePar($user))->values(),
            'documentEdite' => $this->edition ? DocumentMembre::deLaRubrique($this->rubrique)->find($this->edition) : null,
            'niveaux' => self::niveaux(),
            'gestion' => $gestion,
        ]);
    }
}
