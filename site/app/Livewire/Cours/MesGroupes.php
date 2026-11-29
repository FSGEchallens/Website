<?php

namespace App\Livewire\Cours;

use App\Enums\Role;
use App\Models\Groupe;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * « Mes groupes » : les groupes dont le membre connecté est moniteur, avec un lien pour modifier leur page
 * (sous-titre, présentation, prérequis, concours, photos).
 */
#[Title('Mes groupes')]
class MesGroupes extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()->aAuMoins(Role::Moniteur), 403);
    }

    public function render(): View
    {
        return view('livewire.cours.mes-groupes', [
            'groupes' => Groupe::dontMoniteur(auth()->user()),
        ]);
    }
}
