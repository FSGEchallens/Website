<?php

namespace App\Http\Controllers;

use App\Models\Commande;
use App\Models\Vente;
use App\Services\PhotoVente;
use App\Services\Stripe;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Ventes en ligne : page de commande, retour après le paiement Stripe et notifications (webhook) de Stripe.
 */
class BoutiqueController extends Controller
{
    public function show(Request $request, string $slug): View
    {
        $vente = Vente::where('slug', $slug)->firstOrFail();

        // Une vente pas encore ouverte n'est visible que par le comité (aperçu).
        abort_unless($vente->ouverte || ($request->user()?->can('gerer-contenu') ?? false), 404);

        return view('boutique.vente', ['vente' => $vente, 'annule' => $request->boolean('annule')]);
    }

    /**
     * Photo du produit : publique si la vente est ouverte, sinon réservée au comité.
     */
    public function photo(Request $request, Vente $vente, PhotoVente $photos): BinaryFileResponse
    {
        abort_unless($vente->ouverte || ($request->user()?->can('gerer-contenu') ?? false), 404);
        $chemin = $photos->chemin($vente);

        abort_if($chemin === null, 404);

        return response()->file($chemin, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Retour de la page de paiement Stripe : la commande est confirmée dès que Stripe indique qu'elle est payée.
     */
    public function merci(Request $request, Stripe $stripe, string $reference): View
    {
        $commande = Commande::with('vente')->where('reference', $reference)->firstOrFail();
        $session = (string) $request->query('paiement', '');

        // Seule la session de CETTE commande est vérifiée auprès de Stripe.
        if (! $commande->estPayee() && $session !== '' && hash_equals((string) $commande->stripe_session_id, $session)) {
            try {
                $stripe->traiterSession($stripe->session($session));
                $commande->refresh();
            } catch (Throwable $exception) {
                Log::warning('Vérification du paiement Stripe impossible : '.$exception->getMessage());
            }
        }

        return view('boutique.merci', ['commande' => $commande]);
    }

    /**
     * Notification de Stripe (signée) : confirme le paiement même si l'acheteur n'est pas revenu sur le site.
     */
    public function webhook(Request $request, Stripe $stripe): JsonResponse
    {
        $contenu = $request->getContent();

        if (! $stripe->signatureValide($contenu, $request->header('Stripe-Signature'))) {
            return response()->json(['erreur' => 'Signature invalide'], 400);
        }

        $evenement = json_decode($contenu, true);
        $type = $evenement['type'] ?? '';

        if (in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            $stripe->traiterSession((array) ($evenement['data']['object'] ?? []));
        }

        return response()->json(['recu' => true]);
    }
}
