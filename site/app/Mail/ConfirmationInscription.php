<?php

namespace App\Mail;

use App\Models\Inscription;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Confirmation envoyée au représentant légal (ou à l'adulte inscrit lui-même) après une inscription en ligne.
 * Sans n° AVS. Les réponses arrivent à l'adresse de contact du club.
 */
class ConfirmationInscription extends Mailable
{
    public function __construct(public Inscription $inscription, public string $libelleCours) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address((string) config('site.email_contact'), 'FSG Echallens')],
            subject: 'Inscription de '.$this->inscription->participant->prenom.' – '.$this->inscription->cours->groupe->nom.' – FSG Echallens',
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.confirmation-inscription');
    }
}
