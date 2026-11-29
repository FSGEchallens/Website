<?php

namespace App\Services;

use App\Models\Commande;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Paiements en ligne par Stripe Checkout, sans bibliothèque externe (appels directs à l'API de Stripe).
 *
 * - Le site crée une « session de paiement » ; l'acheteur paie sur la page sécurisée de Stripe
 *   (TWINT, cartes… selon les moyens activés dans le tableau de bord Stripe). Le site ne voit jamais les données de carte.
 * - Le paiement est confirmé au retour sur le site ET par la notification webhook (signée), au cas où
 *   l'acheteur fermerait la page avant de revenir.
 *
 * Clés : STRIPE_SECRET et STRIPE_WEBHOOK_SECRET dans le .env (jamais dans Git).
 */
class Stripe
{
    private const API = 'https://api.stripe.com/v1';

    /** Écart maximal accepté entre l'heure de la notification et l'heure du serveur (secondes). */
    private const TOLERANCE_SIGNATURE = 300;

    /**
     * Crée la session de paiement et renvoie l'adresse de la page de paiement Stripe.
     */
    public function creerSessionPaiement(Commande $commande, string $urlRetour, string $urlAnnulation): string
    {
        $vente = $commande->vente;

        $session = $this->requete('post', '/checkout/sessions', [
            'mode' => 'payment',
            'locale' => 'fr',
            'customer_email' => $commande->email,
            'client_reference_id' => $commande->reference,
            'metadata' => ['commande' => $commande->reference],
            'payment_intent_data' => ['description' => $vente->titre.' – commande '.$commande->reference],
            'line_items' => [[
                'quantity' => $commande->quantite,
                'price_data' => [
                    'currency' => 'chf',
                    'unit_amount' => (int) round((float) $vente->prix * 100),
                    'product_data' => ['name' => $vente->titre],
                ],
            ]],
            'success_url' => $urlRetour,
            'cancel_url' => $urlAnnulation,
        ]);

        $commande->forceFill(['stripe_session_id' => $session['id']])->save();

        return (string) $session['url'];
    }

    /**
     * Session de paiement telle que Stripe la connaît (statut du paiement compris).
     *
     * @return array<string, mixed>
     */
    public function session(string $identifiant): array
    {
        return $this->requete('get', '/checkout/sessions/'.rawurlencode($identifiant));
    }

    /**
     * Vérifie la signature d'une notification webhook (en-tête « Stripe-Signature »).
     */
    public function signatureValide(string $contenu, ?string $entete): bool
    {
        $secret = (string) config('services.stripe.webhook_secret');

        if ($secret === '' || $entete === null) {
            return false;
        }

        $horodatage = null;
        $signatures = [];

        foreach (explode(',', $entete) as $partie) {
            [$cle, $valeur] = array_pad(explode('=', trim($partie), 2), 2, '');

            if ($cle === 't') {
                $horodatage = (int) $valeur;
            } elseif ($cle === 'v1') {
                $signatures[] = $valeur;
            }
        }

        if ($horodatage === null || abs(time() - $horodatage) > self::TOLERANCE_SIGNATURE) {
            return false;
        }

        $attendue = hash_hmac('sha256', $horodatage.'.'.$contenu, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($attendue, $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Enregistre le paiement si la session Stripe est payée. Renvoie la commande concernée (ou null).
     *
     * @param  array<string, mixed>  $session
     */
    public function traiterSession(array $session): ?Commande
    {
        $commande = Commande::where('stripe_session_id', $session['id'] ?? '')
            ->where('reference', $session['client_reference_id'] ?? '')
            ->first();

        if ($commande !== null && ($session['payment_status'] ?? null) === 'paid') {
            $paiement = $session['payment_intent'] ?? null;
            $commande->marquerPayee(is_string($paiement) ? $paiement : null);
        }

        return $commande;
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function requete(string $methode, string $chemin, array $donnees = []): array
    {
        $secret = (string) config('services.stripe.secret');

        if ($secret === '') {
            throw new RuntimeException('Le paiement en ligne n’est pas configuré (clé STRIPE_SECRET manquante).');
        }

        $client = Http::withToken($secret)->asForm()->timeout(20)->acceptJson();
        $reponse = $methode === 'get' ? $client->get(self::API.$chemin) : $client->post(self::API.$chemin, $donnees);

        if (! $reponse->successful()) {
            throw new RuntimeException('Stripe a refusé la demande : '.($reponse->json('error.message') ?? 'code '.$reponse->status()));
        }

        return (array) $reponse->json();
    }
}
