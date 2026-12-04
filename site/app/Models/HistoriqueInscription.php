<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un changement de statut ou de « À facturer » d'une inscription : qui, quand, avant → après.
 * Écrit automatiquement à chaque modification de l'inscription (Inscription::booted), affiché dans sa fiche.
 */
#[Fillable(['inscription_id', 'user_id', 'auteur', 'champ', 'avant', 'apres'])]
class HistoriqueInscription extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'historique_inscriptions';

    public const CHAMPS = ['statut' => 'Statut', 'a_facturer' => 'À facturer'];

    /** Auteur noté quand personne n'est connecté (ex. « Famille (en ligne) » pour « Modifier mes inscriptions »). */
    public static ?string $auteurSansConnexion = null;

    /**
     * @return BelongsTo<Inscription, $this>
     */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /**
     * Inscrit les changements de statut et de « À facturer » qui viennent d'être enregistrés.
     */
    public static function noter(Inscription $inscription): void
    {
        $auteur = auth()->user();

        foreach (array_keys(self::CHAMPS) as $champ) {
            if (! $inscription->wasChanged($champ)) {
                continue;
            }

            self::create([
                'inscription_id' => $inscription->id,
                'user_id' => $auteur?->id,
                'auteur' => $auteur instanceof User ? $auteur->nomComplet() : self::$auteurSansConnexion,
                'champ' => $champ,
                'avant' => $inscription->getRawOriginal($champ),
                'apres' => $inscription->getAttribute($champ),
            ]);
        }
    }

    public function libelleChamp(): string
    {
        return self::CHAMPS[$this->champ] ?? $this->champ;
    }

    public function libelleValeur(?string $valeur): string
    {
        if ($valeur === null || $valeur === '') {
            return '—';
        }

        return ($this->champ === 'statut' ? Inscription::STATUTS : Inscription::FACTURATION)[$valeur] ?? $valeur;
    }
}
