<?php

namespace App\Mail;

use App\Models\Decompte;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Prévient le comité qu'un décompte de défraiement vient d'être envoyé et attend sa validation,
 * avec le lien direct vers la fiche (connexion nécessaire). Sans IBAN ni détail des montants.
 */
class DecompteAValider extends Mailable
{
    public function __construct(public Decompte $decompte) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Défraiement à valider : '.$this->decompte->user?->nomComplet().' – '.$this->decompte->titre);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.decompte-a-valider');
    }
}
