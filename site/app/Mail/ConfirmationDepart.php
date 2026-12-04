<?php

namespace App\Mail;

use App\Models\Inscription;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Confirmation à la famille d'une annulation ou d'une démission annoncée en ligne (texte, réponse vers le club).
 */
class ConfirmationDepart extends Mailable
{
    public function __construct(public Inscription $inscription, public string $libelleCours) {}

    public function envelope(): Envelope
    {
        $quoi = $this->inscription->statut === 'demission' ? 'Démission' : 'Annulation';

        return new Envelope(
            replyTo: [new Address((string) config('site.email_contact'), 'FSG Echallens')],
            subject: $quoi.' enregistrée : '.$this->inscription->participant->nomComplet(),
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.confirmation-depart');
    }
}
