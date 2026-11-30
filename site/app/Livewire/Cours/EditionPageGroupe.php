<?php

namespace App\Livewire\Cours;

use App\Livewire\Concerns\TrieParGlisser;
use App\Models\Groupe;
use App\Services\MediasGroupe;
use App\Support\NettoyeurHtml;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Modification de la page publique d'un groupe par ses moniteurs (et le comité) : sous-titre (âge),
 * présentation (avec 5 logos au maximum en dessous), prérequis, concours et photos du diaporama. Le nom, le prix, la catégorie et les cours
 * restent réservés au comité (gestion des groupes). Chaque modification est inscrite au journal.
 */
class EditionPageGroupe extends Component
{
    use TrieParGlisser, WithFileUploads;

    #[Locked]
    public Groupe $groupe;

    public string $age = '';

    public string $description = '';

    public string $prerequis = '';

    public string $concours = '';

    /** Délai entre deux photos du diaporama (secondes). */
    public int $delai_diaporama = 5;

    /** @var array<int, string> photos déjà enregistrées et gardées, dans l'ordre */
    public array $photos = [];

    /** @var array<int, TemporaryUploadedFile> */
    public array $nouvellesPhotos = [];

    /** @var array<int, string> logos sous la présentation déjà enregistrés et gardés, dans l'ordre */
    public array $logos = [];

    /** @var array<int, TemporaryUploadedFile> */
    public array $nouveauxLogos = [];

    public function mount(Groupe $groupe): void
    {
        $this->authorize('modifier-page-groupe', $groupe);

        $this->groupe = $groupe;
        $this->age = (string) $groupe->age;
        $this->description = (string) $groupe->description;
        $this->prerequis = (string) $groupe->prerequis;
        $this->concours = (string) $groupe->concours;
        $this->photos = $groupe->photos ?? [];
        $this->delai_diaporama = $groupe->delai_diaporama ?? 5;
        $this->logos = $groupe->logos_presentation ?? [];
    }

    public function updatedNouvellesPhotos(): void
    {
        $this->validateOnly('nouvellesPhotos.*');
    }

    public function updatedNouveauxLogos(): void
    {
        $this->validateOnly('nouveauxLogos.*');
    }

    public function retirerLogo(int $index): void
    {
        unset($this->logos[$index]);
        $this->logos = array_values($this->logos);
    }

    public function retirerNouveauLogo(int $index): void
    {
        unset($this->nouveauxLogos[$index]);
        $this->nouveauxLogos = array_values($this->nouveauxLogos);
    }

    public function deplacerLogo(int $index, int $sens): void
    {
        $cible = $index + ($sens < 0 ? -1 : 1);

        if (isset($this->logos[$index], $this->logos[$cible])) {
            [$this->logos[$index], $this->logos[$cible]] = [$this->logos[$cible], $this->logos[$index]];
        }
    }

    public function retirerPhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
    }

    public function retirerNouvellePhoto(int $index): void
    {
        unset($this->nouvellesPhotos[$index]);
        $this->nouvellesPhotos = array_values($this->nouvellesPhotos);
    }

    /**
     * Glisser-déposer d'une photo déjà enregistrée : elle prend la place indiquée (0 = première).
     */
    public function trierPhotos(string $nom, int $position): void
    {
        $photos = array_values(array_filter($this->photos, fn ($p) => $p !== $nom));

        if (count($photos) === count($this->photos)) {
            return;
        }

        array_splice($photos, max(0, min($position, count($photos))), 0, [$nom]);
        $this->photos = $photos;
    }

    /**
     * Déplace une photo déjà enregistrée vers la gauche (-1) ou la droite (+1) ; la première s'affiche en premier.
     */
    public function deplacerPhoto(int $index, int $sens): void
    {
        $cible = $index + ($sens < 0 ? -1 : 1);

        if (isset($this->photos[$index], $this->photos[$cible])) {
            [$this->photos[$index], $this->photos[$cible]] = [$this->photos[$cible], $this->photos[$index]];
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'age' => ['nullable', 'string', 'max:5000'],
            'description' => ['nullable', 'string', 'max:50000'],
            'prerequis' => ['nullable', 'string', 'max:5000'],
            'concours' => ['nullable', 'string', 'max:10000'],
            'delai_diaporama' => ['required', 'integer', 'between:'.Groupe::DELAI_MIN.','.Groupe::DELAI_MAX],
            'nouvellesPhotos' => ['array', 'max:'.Groupe::PHOTOS_MAX],
            'nouvellesPhotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:15360'],
            'nouveauxLogos' => ['array', 'max:'.Groupe::LOGOS_PRESENTATION_MAX],
            'nouveauxLogos.*' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'nouvellesPhotos.max' => 'Au maximum '.Groupe::PHOTOS_MAX.' photos par groupe.',
            'nouvellesPhotos.*.image' => 'Un des fichiers choisis n’est pas une image.',
            'nouvellesPhotos.*.mimes' => 'Les photos doivent être au format JPEG, PNG ou WebP.',
            'nouvellesPhotos.*.max' => 'Une photo ne doit pas dépasser 15 Mo.',
            'nouveauxLogos.max' => 'Au maximum '.Groupe::LOGOS_PRESENTATION_MAX.' logos.',
            'nouveauxLogos.*.image' => 'Un des fichiers choisis n’est pas une image.',
            'nouveauxLogos.*.mimes' => 'Les logos doivent être au format PNG, JPEG ou WebP.',
            'nouveauxLogos.*.max' => 'Un logo ne doit pas dépasser 5 Mo.',
        ];
    }

    public function enregistrer(MediasGroupe $medias): void
    {
        $this->authorize('modifier-page-groupe', $this->groupe);
        $this->validate();

        $groupe = $this->groupe->fresh();

        // Seules les photos déjà attachées à CE groupe peuvent être conservées.
        $photosExistantes = $groupe->photos ?? [];
        $photosGardees = array_values(array_filter($this->photos, fn ($nom) => in_array($nom, $photosExistantes, true)));

        if (count($photosGardees) + count($this->nouvellesPhotos) > Groupe::PHOTOS_MAX) {
            throw ValidationException::withMessages(['nouvellesPhotos' => 'Au maximum '.Groupe::PHOTOS_MAX.' photos par groupe.']);
        }

        $logosExistants = $groupe->logos_presentation ?? [];
        $logosGardes = array_values(array_filter($this->logos, fn ($nom) => in_array($nom, $logosExistants, true)));

        if (count($logosGardes) + count($this->nouveauxLogos) > Groupe::LOGOS_PRESENTATION_MAX) {
            throw ValidationException::withMessages(['nouveauxLogos' => 'Au maximum '.Groupe::LOGOS_PRESENTATION_MAX.' logos.']);
        }

        DB::transaction(function () use ($groupe, $medias, $photosExistantes, $photosGardees, $logosExistants, $logosGardes): void {
            $groupe->fill([
                'age' => $this->texteRiche($this->age),
                'description' => $this->texteRiche($this->description),
                'prerequis' => $this->texteRiche($this->prerequis),
                'concours' => $this->texteRiche($this->concours),
            ]);
            $groupe->delai_diaporama = $this->delai_diaporama;

            foreach (array_diff($photosExistantes, $photosGardees) as $photoRetiree) {
                $medias->supprimerPhoto($groupe, $photoRetiree);
            }

            foreach ($this->nouvellesPhotos as $fichier) {
                $photosGardees[] = $medias->enregistrerPhoto($groupe, $fichier->getRealPath());
            }

            $groupe->photos = $photosGardees === [] ? null : $photosGardees;

            foreach (array_diff($logosExistants, $logosGardes) as $logoRetire) {
                $medias->supprimerLogoPresentation($groupe, $logoRetire);
            }

            foreach ($this->nouveauxLogos as $fichier) {
                $logosGardes[] = $medias->enregistrerLogoPresentation($groupe, $fichier->getRealPath());
            }

            $groupe->logos_presentation = $logosGardes === [] ? null : $logosGardes;
            $groupe->save();
            $groupe->journaliserFichiersEnAttente();
        });

        session()->flash('message', 'La page « '.$groupe->nom.' » a été enregistrée.');
        $this->redirectRoute('groupes.show', $groupe->slug, navigate: false);
    }

    private function texteRiche(string $html): ?string
    {
        return NettoyeurHtml::estVide($html) ? null : NettoyeurHtml::nettoyer($html);
    }

    /**
     * Glisser-déposer : l'élément déplacé prend la place indiquée (0 = premier).
     */
    public function trierLogos(string $nom, int $position): void
    {
        $this->logos = $this->placerDansListe($this->logos, $nom, $position);
    }

    public function render(): View
    {
        return view('livewire.cours.edition-page-groupe')->title('Page « '.$this->groupe->nom.' »');
    }
}
