<?php

namespace App\Mail;

use App\Livewire\Inscriptions\EspaceFamille;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Code à 6 chiffres pour « Modifier mes inscriptions » (représentant légal ou adulte inscrit, sans compte).
 */
class CodeFamille extends Mailable
{
    public function __construct(public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address((string) config('site.email_contact'), 'FSG Echallens')],
            subject: 'Votre code : '.$this->code.' – Mes inscriptions – FSG Echallens',
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.code-famille', with: ['minutes' => EspaceFamille::VALIDITE_CODE_MINUTES]);
    }
}
