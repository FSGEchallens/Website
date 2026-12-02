<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Affectation d'un membre à une fonction du comité ou d'une commission (table `fonction_membre`).
 * Modèle à part pour que chaque ajout ou retrait soit inscrit au journal (et restaurable).
 */
#[Fillable(['fonction_id', 'user_id', 'ordre'])]
class AffectationFonction extends Model
{
    use Journalise;

    protected $table = 'fonction_membre';

    /**
     * @return BelongsTo<Fonction, $this>
     */
    public function fonction(): BelongsTo
    {
        return $this->belongsTo(Fonction::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function membre(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function libelleJournal(): string
    {
        return ($this->membre?->nomComplet() ?? 'Membre ?').' – '.($this->fonction?->nom ?? 'fonction ?');
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return ['fonction_id' => 'Fonction', 'user_id' => 'Membre', 'ordre' => 'Ordre'];
    }
}
