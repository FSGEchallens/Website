<?php

namespace App\Mail;

use App\Models\Inscription;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Information aux moniteurs responsables du cours : nouvelle inscription en ligne, avec un lien vers sa fiche
 * (connexion nécessaire). Sans n° AVS. « Répondre » écrit au représentant légal.
 */
class NouvelleInscription extends Mailable
{
    public function __construct(public Inscription $inscription, public string $libelleCours) {}

    public function envelope(): Envelope
    {
        $payeur = $this->inscription->participant->payeur;

        return new Envelope(
            replyTo: $payeur->email ? [new Address($payeur->email, $payeur->nomComplet())] : [],
            subject: 'Nouvelle inscription : '.$this->inscription->participant->nomComplet().' – '.$this->inscription->cours->groupe->nom,
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.nouvelle-inscription');
    }
}
