<?php

namespace App\Livewire\Site;

use App\Models\Cours;
use App\Models\Groupe;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * « Écrire au moniteur » depuis la page d'un groupe : même formulaire et même protection anti-spam que la page
 * Contact, mais le message part à l'adresse privée du moniteur (sinon à son e-mail société), JAMAIS affichée.
 * Seuls les moniteurs et aide-moniteurs d'un cours actif d'un groupe visible peuvent être contactés.
 */
class ContactMoniteur extends FormulaireContact
{
    #[Locked]
    public int $groupeId;

    #[Locked]
    public ?int $moniteurId = null;

    #[Locked]
    public string $nomMoniteur = '';

    public function mount(?int $groupeId = null): void
    {
        $this->groupeId = (int) $groupeId;
        parent::mount();
    }

    /**
     * Ouvre le formulaire pour ce moniteur (bouton « Écrire » d'une fiche de cours).
     */
    #[On('ecrire-moniteur')]
    public function ecrireA(int $id): void
    {
        $moniteur = $this->moniteurAutorise($id);

        if ($moniteur === null) {
            return;
        }

        $this->moniteurId = $moniteur->id;
        $this->nomMoniteur = $moniteur->nomComplet();
        $this->sujet = $this->sujet ?: (string) Groupe::find($this->groupeId)?->nom;
        $this->envoye = false;
        $this->resetErrorBag();
        session()->put('contact.debut', now()->timestamp);
    }

    public function fermer(): void
    {
        $this->moniteurId = null;
        $this->resetErrorBag();
    }

    protected function destinataire(): string
    {
        $moniteur = $this->moniteurId ? $this->moniteurAutorise($this->moniteurId) : null;
        $adresse = $moniteur?->email_prive ?: $moniteur?->email;

        if ($adresse === null) {
            throw ValidationException::withMessages(['message' => 'Ce moniteur ne peut pas être contacté pour le moment. Utilisez la page Contact.']);
        }

        return $adresse;
    }

    protected function contexteMessage(): ?string
    {
        return 'Message pour '.$this->nomMoniteur.', depuis la page du groupe « '.Groupe::find($this->groupeId)?->nom.' ».';
    }

    /**
     * Le membre doit être moniteur d'un cours actif (ou d'une de ses sessions) de ce groupe visible.
     */
    private function moniteurAutorise(int $id): ?User
    {
        $groupe = Groupe::where('visible', true)->find($this->groupeId);

        if ($groupe === null) {
            return null;
        }

        $ids = $groupe->cours()->where('actif', true)->with('sessions')->get()
            ->flatMap(fn (Cours $c) => [...$c->idsMoniteurs(), ...$c->idsAides(), ...$c->sessions->flatMap->idsMoniteurs()->all(), ...$c->sessions->flatMap->idsAides()->all()])
            ->unique();

        return $ids->contains($id) ? User::find($id) : null;
    }

    public function render(): View
    {
        return view('livewire.site.contact-moniteur');
    }
}
