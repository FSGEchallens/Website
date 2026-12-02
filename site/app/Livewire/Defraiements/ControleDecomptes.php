<?php

namespace App\Livewire\Defraiements;

use App\Models\Decompte;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Contrôle des défraiements (comité et caissier·ère) : décomptes envoyés, validés et payés.
 * Par défaut : ceux qui demandent une action (à contrôler, à payer).
 */
#[Title('Contrôle des défraiements')]
class ControleDecomptes extends Component
{
    public ?string $confirmation = null;

    #[Url(as: 'statut')]
    public string $filtre = 'a_traiter';

    public function mount(): void
    {
        $this->authorize('controler-defraiements');
    }

    /**
     * Croix dans la liste : l'auteur tant que le décompte n'est pas envoyé, l'administrateur à tout moment.
     */
    public function supprimer(int $id): void
    {
        $decompte = Decompte::findOrFail($id);
        abort_unless($decompte->peutEtreSupprimePar(auth()->user()), 403);

        $decompte->supprimerAvecJustificatifs();
        $this->confirmation = 'Le décompte « '.$decompte->titre.' » a été supprimé.';
    }

    public function render(): View
    {
        $requete = Decompte::with(['user', 'lignes', 'validateurs'])->where('statut', '!=', 'ouvert');

        $requete = match ($this->filtre) {
            'envoye', 'valide', 'paye' => $requete->where('statut', $this->filtre),
            'tous' => $requete,
            default => $requete->whereIn('statut', ['envoye', 'valide']),
        };

        return view('livewire.defraiements.controle-decomptes', [
            'decomptes' => $requete->orderByRaw("case statut when 'envoye' then 1 when 'valide' then 2 else 3 end")->latest('envoye_le')->get(),
        ]);
    }
}
