<?php

namespace App\Livewire\Ventes;

use App\Mail\LienAchat;
use App\Models\Commande;
use App\Models\Vente;
use App\Services\PhotoVente;
use App\Support\NettoyeurHtml;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Ventes en ligne (comité et administrateur) : créer une vente (ex. vidéo du spectacle), suivre les commandes
 * payées, les exporter pour Excel et envoyer le lien aux acheteurs.
 */
#[Title('Ventes en ligne')]
class GestionVentes extends Component
{
    use WithFileUploads;

    /** null = pas de fenêtre ; 0 = nouvelle vente ; sinon identifiant de la vente modifiée. */
    #[Locked]
    public ?int $edition = null;

    /** Vente dont les commandes sont affichées. */
    #[Locked]
    public ?int $venteChoisie = null;

    public string $titre = '';

    public string $description = '';

    public string $prix = '';

    public int $quantite_max = 5;

    public bool $ouverte = false;

    public string $date_fin = '';

    public string $lien_produit = '';

    public string $message_lien = '';

    /** Photo du produit à importer (affichée sous la description). */
    public ?TemporaryUploadedFile $photo = null;

    public bool $retirerPhoto = false;

    public bool $afficherEnAttente = false;

    public ?string $confirmation = null;

    public function mount(): void
    {
        $this->authorize('gerer-contenu');
        $this->venteChoisie = Vente::latest('id')->value('id');
    }

    public function ajouter(): void
    {
        $this->authorize('gerer-contenu');
        $this->viderFormulaire();
        $this->edition = 0;
    }

    public function modifier(int $id): void
    {
        $this->authorize('gerer-contenu');
        $vente = Vente::findOrFail($id);

        $this->viderFormulaire();
        $this->edition = $vente->id;
        $this->titre = $vente->titre;
        $this->description = (string) $vente->description;
        $this->prix = (string) (float) $vente->prix;
        $this->quantite_max = $vente->quantite_max;
        $this->ouverte = $vente->ouverte;
        $this->date_fin = (string) $vente->date_fin?->toDateString();
        $this->lien_produit = (string) $vente->lien_produit;
        $this->message_lien = (string) $vente->message_lien;
    }

    public function updatedPhoto(): void
    {
        $this->retirerPhoto = false;
        $this->validateOnly('photo', ['photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360']]);
    }

    public function annuler(): void
    {
        $this->viderFormulaire();
    }

    public function choisir(int $id): void
    {
        $this->venteChoisie = Vente::findOrFail($id)->id;
        $this->confirmation = null;
    }

    public function enregistrer(): void
    {
        $this->authorize('gerer-contenu');
        $this->prix = str_replace(',', '.', trim($this->prix));

        $this->validate([
            'titre' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:50000'],
            'prix' => ['required', 'numeric', 'min:1', 'max:9999'],
            'quantite_max' => ['required', 'integer', 'min:1', 'max:50'],
            'ouverte' => ['boolean'],
            'date_fin' => ['nullable', 'date'],
            'lien_produit' => ['nullable', 'url:https', 'max:2000'],
            'message_lien' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360'],
        ], [], ['photo' => 'photo', 'prix' => 'prix', 'quantite_max' => 'quantité maximale', 'date_fin' => 'date de fin', 'lien_produit' => 'lien']);

        $vente = $this->edition ? Vente::findOrFail($this->edition) : new Vente;

        $vente->fill([
            'titre' => trim($this->titre),
            'description' => NettoyeurHtml::estVide($this->description) ? null : NettoyeurHtml::nettoyer($this->description),
            'prix' => $this->prix,
            'quantite_max' => $this->quantite_max,
            'ouverte' => $this->ouverte,
            'date_fin' => $this->date_fin ?: null,
            'lien_produit' => trim($this->lien_produit) ?: null,
            'message_lien' => trim($this->message_lien) ?: null,
        ]);

        if (! $vente->exists) {
            $vente->slug = Vente::slugLibre($vente->titre);
        }

        $vente->save();

        $photos = app(PhotoVente::class);

        if ($this->photo !== null) {
            $vente->photo = $photos->enregistrer($vente, $this->photo->getRealPath());
            $vente->save();
        } elseif ($this->retirerPhoto && $vente->photo !== null) {
            $photos->supprimer($vente);
            $vente->photo = null;
            $vente->save();
        }

        $this->viderFormulaire();
        $this->venteChoisie = $vente->id;
        $this->confirmation = 'La vente « '.$vente->titre.' » a été enregistrée.';
    }

    /**
     * Envoie le lien à toutes les commandes payées qui ne l'ont pas encore reçu.
     */
    public function envoyerLiens(): void
    {
        $this->authorize('gerer-contenu');
        $vente = Vente::findOrFail($this->venteChoisie);

        if ($vente->lien_produit === null) {
            $this->confirmation = 'Indiquez d’abord le lien à envoyer (bouton « Modifier » de la vente).';

            return;
        }

        $commandes = $vente->commandes()->where('statut', Commande::PAYEE)->whereNull('lien_envoye_le')->get();

        foreach ($commandes as $commande) {
            $this->envoyerLien($commande);
        }

        $this->confirmation = $commandes->isEmpty()
            ? 'Toutes les commandes payées ont déjà reçu le lien.'
            : 'Le lien a été envoyé à '.$commandes->count().' commande(s).';
    }

    /**
     * Renvoie le lien à un acheteur (ex. e-mail perdu).
     */
    public function renvoyerLien(int $id): void
    {
        $this->authorize('gerer-contenu');
        $commande = Commande::with('vente')->where('statut', Commande::PAYEE)->findOrFail($id);

        if ($commande->vente->lien_produit === null) {
            $this->confirmation = 'Indiquez d’abord le lien à envoyer (bouton « Modifier » de la vente).';

            return;
        }

        $this->envoyerLien($commande);
        $this->confirmation = 'Le lien a été renvoyé à '.$commande->email.'.';
    }

    private function envoyerLien(Commande $commande): void
    {
        Mail::to($commande->email)->send(new LienAchat($commande));
        $commande->forceFill(['lien_envoye_le' => now()])->save();
    }

    private function viderFormulaire(): void
    {
        $this->reset('edition', 'titre', 'description', 'prix', 'quantite_max', 'ouverte', 'date_fin', 'lien_produit', 'message_lien', 'photo', 'retirerPhoto', 'confirmation');
        $this->resetValidation();
    }

    public function render(): View
    {
        $vente = $this->venteChoisie ? Vente::find($this->venteChoisie) : null;
        $commandes = $vente?->commandes()->when(! $this->afficherEnAttente, fn ($q) => $q->where('statut', Commande::PAYEE))->get() ?? collect();
        $payees = $vente?->commandes()->where('statut', Commande::PAYEE);

        return view('livewire.ventes.gestion-ventes', [
            'ventes' => Vente::withCount(['commandes as commandes_payees' => fn ($q) => $q->where('statut', Commande::PAYEE)])->latest('id')->get(),
            'vente' => $vente,
            'venteEditee' => $this->edition ? Vente::find($this->edition) : null,
            'commandes' => $commandes,
            'totalQuantite' => (int) ($payees?->sum('quantite') ?? 0),
            'totalMontant' => (float) ($vente?->commandes()->where('statut', Commande::PAYEE)->sum('montant') ?? 0),
            'liensAEnvoyer' => $vente?->commandes()->where('statut', Commande::PAYEE)->whereNull('lien_envoye_le')->count() ?? 0,
        ]);
    }
}
