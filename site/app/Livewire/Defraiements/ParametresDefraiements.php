<?php

namespace App\Livewire\Defraiements;

use App\Models\Parametre;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Tarifs des défraiements (comité) : forfait par jour de cours, forfait par jour d'arbitrage, prix du kilomètre,
 * et la personne qui paie les décomptes (caissier·ère). Un changement ne modifie pas les lignes déjà saisies.
 */
#[Title('Tarifs des défraiements')]
class ParametresDefraiements extends Component
{
    public string $forfait_cours = '';

    public string $forfait_arbitrage = '';

    public string $prix_km = '';

    public string $caissier_id = '';

    public ?string $confirmation = null;

    public function mount(): void
    {
        $this->authorize('gerer-defraiements');
        $this->forfait_cours = number_format(Parametre::nombre('defraiement.forfait_cours', 20), 2, '.', '');
        $this->forfait_arbitrage = number_format(Parametre::nombre('defraiement.forfait_arbitrage', 30), 2, '.', '');
        $this->prix_km = number_format(Parametre::nombre('defraiement.prix_km', 0.7), 2, '.', '');
        $this->caissier_id = (string) Parametre::valeur('defraiement.caissier_id', '');
    }

    public function enregistrer(): void
    {
        $this->authorize('gerer-defraiements');
        [$this->forfait_cours, $this->forfait_arbitrage, $this->prix_km] = array_map(fn ($v) => str_replace(',', '.', trim($v)), [$this->forfait_cours, $this->forfait_arbitrage, $this->prix_km]);

        $this->validate([
            'forfait_cours' => ['required', 'numeric', 'min:0', 'max:1000'],
            'forfait_arbitrage' => ['required', 'numeric', 'min:0', 'max:1000'],
            'prix_km' => ['required', 'numeric', 'min:0', 'max:10'],
            'caissier_id' => ['nullable', 'integer', 'exists:users,id'],
        ], [], ['forfait_cours' => 'forfait cours', 'forfait_arbitrage' => 'forfait arbitrage', 'prix_km' => 'prix du km', 'caissier_id' => 'caissier·ère']);

        Parametre::definir('defraiement.forfait_cours', number_format((float) $this->forfait_cours, 2, '.', ''));
        Parametre::definir('defraiement.forfait_arbitrage', number_format((float) $this->forfait_arbitrage, 2, '.', ''));
        Parametre::definir('defraiement.prix_km', number_format((float) $this->prix_km, 2, '.', ''));
        Parametre::definir('defraiement.caissier_id', $this->caissier_id !== '' ? $this->caissier_id : null);

        $this->confirmation = 'Les tarifs ont été enregistrés. Ils s’appliquent aux prochaines lignes saisies.';
    }

    public function render(): View
    {
        return view('livewire.defraiements.parametres-defraiements', [
            'membres' => User::whereNull('date_sortie')->orderBy('nom')->orderBy('prenom')->get(),
        ]);
    }
}
