<?php

namespace App\Livewire\Membres;

use App\Models\SalaireHoraire;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tableau du salaire horaire d'un membre : date de début de validité, montant et motif (obligatoire).
 * Comité et administrateur (selon le droit de modifier la fiche) : ajoutent ou suppriment une ligne.
 * « Mon profil » : le même tableau, en lecture seule. Tout est inscrit au journal.
 */
class SalairesHoraires extends Component
{
    #[Locked]
    public int $membreId;

    #[Locked]
    public bool $lectureSeule = false;

    public bool $ajout = false;

    public string $valable_des = '';

    public string $montant = '';

    public string $motif = '';

    public ?string $confirmation = null;

    public function mount(User $membre, bool $lectureSeule = false): void
    {
        $this->membreId = $membre->id;
        $this->lectureSeule = $lectureSeule;

        if ($lectureSeule) {
            abort_unless($membre->id === auth()->id() || auth()->user()->can('modifier-membre', $membre), 403);
        } else {
            $this->authorize('modifier-membre', $membre);
        }
    }

    public function ouvrirAjout(): void
    {
        $this->autoriser();
        $this->reset('montant', 'motif', 'confirmation');
        $this->valable_des = now()->toDateString();
        $this->resetValidation();
        $this->ajout = true;
    }

    public function fermer(): void
    {
        $this->ajout = false;
        $this->resetValidation();
    }

    public function ajouter(): void
    {
        $this->autoriser();
        $this->montant = str_replace([',', ' ', '\''], ['.', '', ''], trim($this->montant));

        $this->validate([
            'valable_des' => ['required', 'date', 'after:1990-01-01', 'before:'.now()->addYears(2)->toDateString()],
            'montant' => ['required', 'numeric', 'min:0', 'max:999.99', 'decimal:0,2'],
            'motif' => ['required', 'string', 'max:500'],
        ], [
            'motif.required' => 'Indiquez le motif (ex. brevet J+S obtenu, nouvelle saison).',
        ], ['valable_des' => 'date de début', 'montant' => 'montant', 'motif' => 'motif']);

        // Une seule ligne par date de début (comparaison sur le jour).
        if (SalaireHoraire::where('user_id', $this->membreId)->whereDate('valable_des', $this->valable_des)->exists()) {
            $this->addError('valable_des', 'Il y a déjà un salaire qui commence à cette date : supprimez-le d’abord.');

            return;
        }

        SalaireHoraire::create([
            'user_id' => $this->membreId,
            'valable_des' => $this->valable_des,
            'montant' => number_format((float) $this->montant, 2, '.', ''),
            'motif' => trim($this->motif),
        ]);

        $this->ajout = false;
        $this->confirmation = 'Le salaire horaire a été ajouté.';
    }

    public function supprimer(int $id): void
    {
        $this->autoriser();
        SalaireHoraire::where('user_id', $this->membreId)->findOrFail($id)->delete();
        $this->confirmation = 'La ligne a été supprimée.';
    }

    public function render(): View
    {
        return view('livewire.membres.salaires-horaires', [
            'salaires' => SalaireHoraire::where('user_id', $this->membreId)->orderByDesc('valable_des')->get(),
            'actuel' => SalaireHoraire::pour($this->membreId, now()),
        ]);
    }

    private function autoriser(): void
    {
        abort_if($this->lectureSeule, 403);
        $this->authorize('modifier-membre', User::findOrFail($this->membreId));
    }
}
