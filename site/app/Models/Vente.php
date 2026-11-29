<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Database\Factories\VenteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Vente en ligne (ex. « Vidéo du spectacle 2027 ») : payée d'avance par Stripe Checkout.
 * `lien_produit` (ex. lien de la vidéo) est envoyé par e-mail aux acheteurs quand le comité le décide.
 */
#[Fillable(['titre', 'description', 'prix', 'quantite_max', 'ouverte', 'date_fin', 'lien_produit', 'message_lien'])]
class Vente extends Model
{
    /** @use HasFactory<VenteFactory> */
    use HasFactory, Journalise;

    public const DISQUE = 'local';

    public const DOSSIER = 'ventes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prix' => 'decimal:2',
            'quantite_max' => 'integer',
            'ouverte' => 'boolean',
            'date_fin' => 'date',
        ];
    }

    /**
     * @return HasMany<Commande, $this>
     */
    public function commandes(): HasMany
    {
        return $this->hasMany(Commande::class)->latest('id');
    }

    /**
     * Les commandes sont-elles possibles maintenant ? (ouverte, et date de fin pas dépassée)
     */
    public function estOuverte(): bool
    {
        return $this->ouverte && ($this->date_fin === null || ! $this->date_fin->endOfDay()->isPast());
    }

    public function urlPhoto(): ?string
    {
        return $this->photo === null ? null : route('boutique.photo', ['vente' => $this->id, 'v' => substr(md5($this->photo), 0, 8)]);
    }

    public function prixFormate(): string
    {
        return self::formaterMontant((float) $this->prix);
    }

    /**
     * « CHF 25.– » ou « CHF 22.50 ».
     */
    public static function formaterMontant(float $montant): string
    {
        return 'CHF '.(fmod($montant, 1.0) === 0.0 ? number_format($montant, 0, '.', '\'').'.–' : number_format($montant, 2, '.', '\''));
    }

    /**
     * Adresse de page libre tirée du titre (« video-spectacle-2027 », sinon « …-2 »).
     */
    public static function slugLibre(string $titre): string
    {
        $base = Str::slug($titre) ?: 'vente';
        $slug = $base;

        for ($numero = 2; static::where('slug', $slug)->exists(); $numero++) {
            $slug = $base.'-'.$numero;
        }

        return $slug;
    }

    public function libelleJournal(): string
    {
        return 'Vente « '.$this->titre.' »';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return [
            'titre' => 'Titre', 'slug' => 'Adresse de la page', 'description' => 'Description', 'prix' => 'Prix',
            'quantite_max' => 'Quantité maximale', 'ouverte' => 'Commandes ouvertes', 'date_fin' => 'Date de fin',
            'lien_produit' => 'Lien envoyé aux acheteurs', 'message_lien' => 'Message avec le lien', 'photo' => 'Photo',
        ];
    }
}
