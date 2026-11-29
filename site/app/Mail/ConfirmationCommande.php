<?php

namespace App\Mail;

use App\Models\Commande;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Confirmation envoyée à l'acheteur quand Stripe a confirmé le paiement (sert de quittance).
 */
class ConfirmationCommande extends Mailable
{
    public function __construct(public Commande $commande) {}

    public function envelope(): Envelope
    {
        // Les réponses arrivent à l'adresse de contact du club (pas à noreply@).
        return new Envelope(replyTo: [new Address((string) config('site.email_contact'), 'FSG Echallens')], subject: 'Confirmation de votre commande '.$this->commande->reference.' – FSG Echallens');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.confirmation-commande');
    }
}
