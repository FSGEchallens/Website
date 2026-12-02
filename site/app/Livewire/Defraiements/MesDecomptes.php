<?php

namespace App\Livewire\Defraiements;

use App\Models\Decompte;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * « Mes défraiements » (tous les membres connectés) : liste de ses décomptes et création d'un nouveau décompte.
 */
#[Title('Mes défraiements')]
class MesDecomptes extends Component
{
    public string $titre = '';

    public function mount(): void
    {
        $this->titre = 'Défraiements '.now()->locale('fr_CH')->translatedFormat('F Y');
    }

    public function creer(): void
    {
        $this->validate(['titre' => ['required', 'string', 'max:150']], [], ['titre' => 'titre']);

        $decompte = Decompte::create(['user_id' => auth()->id(), 'titre' => trim($this->titre), 'statut' => 'ouvert']);

        $this->redirectRoute('defraiements.fiche', $decompte);
    }

    public function render(): View
    {
        return view('livewire.defraiements.mes-decomptes', [
            'decomptes' => Decompte::with('lignes')->where('user_id', auth()->id())->latest('id')->get(),
            'ouvert' => Decompte::where('user_id', auth()->id())->where('statut', 'ouvert')->exists(),
        ]);
    }
}
