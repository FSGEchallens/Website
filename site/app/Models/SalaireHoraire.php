<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Salaire horaire d'un membre, valable à partir d'une date (avec le motif du changement). Le salaire d'un jour
 * donné est celui de la ligne la plus récente qui commence ce jour-là ou avant (`pour()`).
 */
#[Fillable(['user_id', 'valable_des', 'montant', 'motif'])]
class SalaireHoraire extends Model
{
    use Journalise;

    protected $table = 'salaires_horaires';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['valable_des' => 'date', 'montant' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function membre(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Salaire valable pour ce membre à cette date, ou null s'il n'y en a pas.
     */
    public static function pour(int $userId, CarbonInterface|string $date): ?self
    {
        return static::where('user_id', $userId)->whereDate('valable_des', '<=', $date)->orderByDesc('valable_des')->first();
    }

    public function libelleJournal(): string
    {
        return 'Salaire horaire de '.($this->membre?->nomComplet() ?? '?').' dès le '.$this->valable_des?->format('d.m.Y');
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return ['user_id' => 'Membre', 'valable_des' => 'Valable dès', 'montant' => 'Montant (CHF / h)', 'motif' => 'Motif'];
    }
}
