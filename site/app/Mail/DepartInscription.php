<?php

namespace App\Mail;

use App\Models\Inscription;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Annulation ou démission annoncée par la famille (« Modifier mes inscriptions ») : information aux moniteurs
 * responsables du cours (texte, sans n° AVS, lien vers la fiche). « Répondre » écrit au représentant légal.
 */
class DepartInscription extends Mailable
{
    public function __construct(public Inscription $inscription, public string $libelleCours) {}

    public function envelope(): Envelope
    {
        $payeur = $this->inscription->participant->payeur;
        $quoi = $this->inscription->statut === 'demission' ? 'Démission' : 'Annulation';

        return new Envelope(
            replyTo: $payeur->email ? [new Address($payeur->email, $payeur->nomComplet())] : [],
            subject: $quoi.' : '.$this->inscription->participant->nomComplet().' – '.$this->inscription->cours?->groupe?->nom,
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.depart-inscription');
    }
}
