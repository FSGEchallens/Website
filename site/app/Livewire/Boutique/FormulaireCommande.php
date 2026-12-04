<?php

namespace App\Livewire\Boutique;

use App\Models\Commande;
use App\Models\Vente;
use App\Services\Stripe;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * Formulaire de commande d'une vente en ligne. La commande est créée « en attente », puis l'acheteur
 * est envoyé sur la page de paiement Stripe ; elle ne devient « payée » qu'une fois le paiement confirmé.
 */
class FormulaireCommande extends Component
{
    public const COMMANDES_MAX = 5;

    #[Locked]
    public int $venteId;

    public string $prenom = '';

    public string $nom = '';

    public string $email = '';

    /** Adresse e-mail saisie une 2e fois (contre les fautes de frappe : le lien d'achat y est envoyé). */
    public string $email_confirmation = '';

    public int $quantite = 1;

    /** Champ piège : invisible pour les humains, rempli par les robots. */
    public string $site_web = '';

    public function mount(int $venteId): void
    {
        $this->venteId = $venteId;
    }

    public function commander(Stripe $stripe): void
    {
        $vente = Vente::findOrFail($this->venteId);

        // Comparaison sans tenir compte des majuscules ni des espaces autour.
        $this->email = mb_strtolower(trim($this->email));
        $this->email_confirmation = mb_strtolower(trim($this->email_confirmation));

        $this->validate([
            'prenom' => ['required', 'string', 'max:80', 'not_regex:/[\r\n<>]/'],
            'nom' => ['required', 'string', 'max:80', 'not_regex:/[\r\n<>]/'],
            'email' => ['required', 'email', 'max:255'],
            // Erreur affichée sous le 2e champ.
            'email_confirmation' => ['required', 'same:email'],
            'quantite' => ['required', 'integer', 'min:1', 'max:'.$vente->quantite_max],
        ], [
            'prenom.not_regex' => 'Le prénom contient des caractères non autorisés.',
            'nom.not_regex' => 'Le nom contient des caractères non autorisés.',
            'email_confirmation.same' => 'Les deux adresses e-mail ne sont pas identiques. Vérifiez-les.',
            'email_confirmation.required' => 'Saisissez une deuxième fois votre adresse e-mail.',
        ], ['prenom' => 'prénom', 'email' => 'adresse e-mail', 'quantite' => 'quantité']);

        if (! $vente->estOuverte()) {
            throw ValidationException::withMessages(['quantite' => 'Les commandes sont fermées.']);
        }

        // Robot : le champ piège est rempli. On ne crée rien.
        if ($this->site_web !== '') {
            return;
        }

        $cle = 'commande:'.request()->ip();

        if (RateLimiter::tooManyAttempts($cle, self::COMMANDES_MAX)) {
            throw ValidationException::withMessages(['email' => 'Trop de commandes depuis votre connexion. Réessayez dans quelques minutes.']);
        }

        RateLimiter::hit($cle, 10 * 60);

        $commande = Commande::create([
            'vente_id' => $vente->id,
            'prenom' => trim($this->prenom),
            'nom' => trim($this->nom),
            'email' => mb_strtolower(trim($this->email)),
            'quantite' => $this->quantite,
            'montant' => round((float) $vente->prix * $this->quantite, 2),
        ]);

        try {
            $url = $stripe->creerSessionPaiement(
                $commande,
                // « paiement » et non « session_id » : ce nom de paramètre est bloqué par le pare-feu du serveur (règle OWASP 943120).
                route('boutique.merci', $commande->reference).'?paiement={CHECKOUT_SESSION_ID}',
                route('boutique.vente', ['slug' => $vente->slug, 'annule' => 1]),
            );
        } catch (Throwable $exception) {
            Log::error('Création du paiement Stripe impossible : '.$exception->getMessage());

            throw ValidationException::withMessages(['email' => 'Le paiement en ligne est momentanément indisponible. Réessayez plus tard ou contactez-nous.']);
        }

        $this->redirect($url);
    }

    public function render(): View
    {
        return view('livewire.boutique.formulaire-commande', ['vente' => Vente::findOrFail($this->venteId)]);
    }
}
