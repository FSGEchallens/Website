<?php

namespace App\Mail;

use App\Models\Commande;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Envoi du lien (ex. vidéo du spectacle) aux acheteurs dont la commande est payée.
 */
class LienAchat extends Mailable
{
    public function __construct(public Commande $commande) {}

    public function envelope(): Envelope
    {
        // Les réponses arrivent à l'adresse de contact du club (pas à noreply@).
        return new Envelope(replyTo: [new Address((string) config('site.email_contact'), 'FSG Echallens')], subject: $this->commande->vente->titre.' – votre lien');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.lien-achat');
    }
}
