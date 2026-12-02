<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tâche à faire à la main dans l'espace client VTX (les e-mails de la société ne peuvent pas être gérés depuis le
 * site). Créée par `App\Services\TachesMessagerie` ; validée par le webmaster (« Fait »).
 */
#[Fillable(['type', 'user_id', 'fonction_id', 'adresse', 'cible', 'details', 'a_faire_des', 'statut', 'fait_le', 'fait_par'])]
class TacheMessagerie extends Model
{
    protected $table = 'taches_messagerie';

    public const TYPES = [
        'creer_boite' => 'Créer une boîte e-mail',
        'renommer_boite' => 'Changer l’adresse d’une boîte e-mail',
        'modifier_deviation' => 'Changer la déviation',
        'ajouter_liste' => 'Ajouter à une liste de distribution',
        'retirer_liste' => 'Retirer d’une liste de distribution',
        'creer_liste' => 'Créer une liste de distribution',
        'supprimer_liste' => 'Supprimer une liste de distribution',
        'message_absence' => 'Mettre un message d’absence',
        'supprimer_boite' => 'Supprimer une boîte e-mail',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['a_faire_des' => 'date', 'fait_le' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function membre(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteurValidation(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fait_par');
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeEnAttente(Builder $query): void
    {
        $query->where('statut', 'a_faire');
    }

    public function estPrete(): bool
    {
        return $this->a_faire_des === null || $this->a_faire_des->lte(today());
    }

    /**
     * Phrase à suivre dans VTX, ex. « Créer la boîte lea@gymechallens.ch avec déviation vers lea@exemple.ch ».
     */
    public function description(): string
    {
        $qui = $this->membre?->nomComplet();

        return match ($this->type) {
            'creer_boite' => 'Créer la boîte '.$this->adresse.($this->cible ? ' avec déviation vers '.$this->cible : ' (pas d’e-mail privé pour la déviation)'),
            'renommer_boite' => 'Changer l’adresse '.$this->details.' en '.$this->adresse.($this->cible ? ' (déviation vers '.$this->cible.')' : ''),
            'modifier_deviation' => 'Changer la déviation de '.$this->adresse.' vers '.($this->cible ?: '— (plus d’e-mail privé)'),
            'ajouter_liste' => 'Ajouter '.$this->cible.($qui ? ' ('.$qui.')' : '').' à la liste '.$this->adresse.($this->details ? ' – '.$this->details : ''),
            'retirer_liste' => 'Retirer '.$this->cible.($qui ? ' ('.$qui.')' : '').' de la liste '.$this->adresse.($this->details ? ' – '.$this->details : ''),
            'creer_liste' => 'Créer la liste de distribution '.$this->adresse.($this->details ? ' – '.$this->details : ''),
            'supprimer_liste' => 'Supprimer la liste de distribution '.$this->adresse.($this->details ? ' – '.$this->details : ''),
            'message_absence' => 'Mettre un message d’absence sur '.$this->adresse.($qui ? ' ('.$qui.' a quitté la société)' : ''),
            'supprimer_boite' => 'Supprimer la boîte '.$this->adresse.($qui ? ' ('.$qui.')' : ''),
            default => (string) $this->details,
        };
    }
}
