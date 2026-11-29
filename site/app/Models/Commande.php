<?php

namespace App\Models;

use App\Mail\ConfirmationCommande;
use App\Models\Concerns\Journalise;
use Database\Factories\CommandeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Commande d'un acheteur pour une vente en ligne. Elle n'est « payée » que lorsque Stripe a confirmé
 * le paiement (retour de la page de paiement ou notification webhook) : pas de commande impayée à relancer.
 */
#[Fillable(['vente_id', 'prenom', 'nom', 'email', 'quantite', 'montant'])]
class Commande extends Model
{
    /** @use HasFactory<CommandeFactory> */
    use HasFactory, Journalise, MassPrunable;

    /** Une commande jamais payée est effacée après ce délai (la page de paiement Stripe expire après 24 h). */
    public const JOURS_AVANT_EFFACEMENT = 2;

    public const EN_ATTENTE = 'en_attente';

    public const PAYEE = 'payee';

    public const STATUTS = [self::EN_ATTENTE => 'Paiement en attente', self::PAYEE => 'Payée'];

    protected static function booted(): void
    {
        static::creating(function (Commande $commande): void {
            $commande->reference ??= self::nouvelleReference();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantite' => 'integer',
            'montant' => 'decimal:2',
            'payee_le' => 'datetime',
            'lien_envoye_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Vente, $this>
     */
    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    /**
     * Commandes jamais payées (paiement abandonné) : effacées chaque nuit par « model:prune » après 2 jours.
     * Elles ne comptent dans aucun total et ne reçoivent aucun e-mail ; on ne garde pas leurs données personnelles (nLPD).
     *
     * @return Builder<Commande>
     */
    public function prunable(): Builder
    {
        return static::where('statut', self::EN_ATTENTE)->where('created_at', '<', now()->subDays(self::JOURS_AVANT_EFFACEMENT));
    }

    public function estPayee(): bool
    {
        return $this->statut === self::PAYEE;
    }

    public function nomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    /**
     * Enregistre le paiement confirmé par Stripe et envoie la confirmation à l'acheteur.
     * Sans effet si la commande est déjà payée (Stripe peut prévenir plusieurs fois).
     */
    public function marquerPayee(?string $paiementStripe = null): bool
    {
        $miseAJour = static::whereKey($this->id)->where('statut', '!=', self::PAYEE)->update([
            'statut' => self::PAYEE,
            'payee_le' => now(),
            'stripe_paiement_id' => $paiementStripe,
            'updated_at' => now(),
        ]);

        if ($miseAJour === 0) {
            return false;
        }

        $this->refresh();
        Mail::to($this->email)->send(new ConfirmationCommande($this));

        return true;
    }

    /**
     * Référence courte et lisible, ex. « FSG-7K3M9Q ».
     */
    public static function nouvelleReference(): string
    {
        do {
            $reference = 'FSG-'.Str::upper(Str::random(6));
        } while (static::where('reference', $reference)->exists());

        return $reference;
    }

    public function libelleJournal(): string
    {
        return 'Commande '.$this->reference.' ('.$this->nomComplet().')';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return [
            'prenom' => 'Prénom', 'nom' => 'Nom', 'email' => 'E-mail', 'quantite' => 'Quantité', 'montant' => 'Montant',
            'statut' => 'Statut', 'payee_le' => 'Payée le', 'lien_envoye_le' => 'Lien envoyé le',
        ];
    }
}
