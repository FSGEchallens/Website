<?php

namespace App\Livewire\Site;

use App\Models\BlocContenu;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * PDF des conditions générales (« Informations saison », mis à jour chaque année), remplacé par le comité et
 * l'administrateur depuis la page d'inscription. Le formulaire d'inscription y renvoie.
 * L'ancien fichier est archivé dans le journal (bloc « inscription.conditions », restaurable).
 */
class DocumentConditions extends Component
{
    use WithFileUploads;

    public const DISQUE = 'local';

    public const CHEMIN = 'documents/conditions-generales.pdf';

    public ?TemporaryUploadedFile $fichier = null;

    public function mount(): void
    {
        $this->authorize('gerer-contenu');
    }

    public static function existe(): bool
    {
        return Storage::disk(self::DISQUE)->exists(self::CHEMIN);
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rules(): array
    {
        return ['fichier' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:10240']];
    }

    public function updatedFichier(): void
    {
        $this->validateOnly('fichier');
    }

    public function enregistrer(): void
    {
        $this->authorize('gerer-contenu');
        $this->validate();

        $contenu = (string) file_get_contents($this->fichier->getRealPath());

        if (! str_starts_with($contenu, '%PDF-')) {
            $this->addError('fichier', 'Ce fichier n’est pas un PDF valide.');

            return;
        }

        $bloc = BlocContenu::where('cle', 'inscription.conditions')->firstOrFail();
        $bloc->archiverFichier('fichier', self::DISQUE, self::CHEMIN);

        Storage::disk(self::DISQUE)->put(self::CHEMIN, $contenu);

        $bloc->journaliserFichiersEnAttente();

        session()->flash('conditions_remplacees', true);
        $this->redirectRoute('inscription');
    }

    public function render(): View
    {
        return view('livewire.site.document-conditions', [
            'existe' => self::existe(),
            'version' => self::existe() ? Storage::disk(self::DISQUE)->lastModified(self::CHEMIN) : null,
        ]);
    }
}
