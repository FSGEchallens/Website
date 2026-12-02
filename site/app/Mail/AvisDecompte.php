<?php

namespace App\Mail;

use App\Models\Decompte;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Avis sur un décompte de défraiement, avec le lien direct vers la fiche (connexion nécessaire) :
 * - « valide » : aux caissières (fonction Caissier-ère du comité), il peut être payé ;
 * - « renvoye » : à l'auteur, avec la note du comité ;
 * - « paye » : à l'auteur, le montant a été versé.
 * Jamais d'IBAN complet.
 */
class AvisDecompte extends Mailable
{
    public const SUJETS = [
        'valide' => 'Défraiement validé, à payer',
        'renvoye' => 'Votre défraiement est à corriger',
        'paye' => 'Votre défraiement a été payé',
    ];

    public function __construct(public Decompte $decompte, public string $avis) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (self::SUJETS[$this->avis] ?? 'Défraiement').' : '.$this->decompte->titre.' – FSG Echallens');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.avis-decompte');
    }
}
