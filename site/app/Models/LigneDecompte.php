<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'un décompte de défraiement. Montant = minutes / 60 × salaire horaire (cours donné, groupe à titre
 * informatif), km × prix du km, 1 × forfait, ou le montant saisi pour les frais. Le taux est copié au moment de la saisie.
 */
#[Fillable(['decompte_id', 'type', 'groupe_id', 'date', 'description', 'quantite', 'taux', 'montant', 'justificatif', 'justificatif_nom'])]
class LigneDecompte extends Model
{
    use Journalise;

    protected $table = 'lignes_decompte';

    public const TYPES = [
        'cours' => 'Cours donné',
        'forfait_cours' => 'Forfait cours',
        'forfait_arbitrage' => 'Forfait arbitrage',
        'km' => 'Déplacement',
        'frais_justifie' => 'Frais avec justificatif',
        'frais_simple' => 'Frais sans justificatif',
    ];

    /** Parties du décompte (chacune avec son sous-total) : titre => types. */
    public const SECTIONS = [
        'Cours donnés' => ['cours'],
        'Forfaits cours et arbitrage' => ['forfait_cours', 'forfait_arbitrage'],
        'Déplacements' => ['km'],
        'Frais avec justificatif' => ['frais_justifie'],
        'Frais sans justificatif' => ['frais_simple'],
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['date' => 'date', 'quantite' => 'decimal:2', 'taux' => 'decimal:2', 'montant' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Decompte, $this>
     */
    public function decompte(): BelongsTo
    {
        return $this->belongsTo(Decompte::class);
    }

    /**
     * @return BelongsTo<Groupe, $this>
     */
    public function groupe(): BelongsTo
    {
        return $this->belongsTo(Groupe::class);
    }

    /**
     * « 90 min », « 42 km » ou « 1 ».
     */
    public function libelleQuantite(): string
    {
        $nombre = rtrim(rtrim(number_format((float) $this->quantite, 2, '.', ''), '0'), '.');

        return match ($this->type) {
            'cours' => $nombre.' min',
            'km' => $nombre.' km',
            default => '1',
        };
    }

    /**
     * Description avec le groupe du cours (ex. « Agrès kids – remplacement »).
     */
    public function libelleDescription(): string
    {
        return collect([$this->groupe?->nom, $this->description])->filter()->implode(' – ');
    }

    public function libelleType(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function estImage(): bool
    {
        return $this->justificatif !== null && str_ends_with(strtolower($this->justificatif), '.jpg');
    }

    public function libelleJournal(): string
    {
        return $this->libelleType().' du '.$this->date?->format('d.m.Y').' (décompte n° '.$this->decompte_id.')';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return [
            'decompte_id' => 'Décompte', 'type' => 'Type', 'groupe_id' => 'Groupe', 'date' => 'Date', 'description' => 'Description', 'quantite' => 'Quantité',
            'taux' => 'Taux', 'montant' => 'Montant', 'justificatif' => 'Justificatif', 'justificatif_nom' => 'Nom du justificatif',
        ];
    }
}
