<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Décompte de défraiement d'une personne (cours donnés, forfaits, kilomètres, frais).
 *
 * Cycle : ouvert (on ajoute des lignes pendant plusieurs mois) → envoyé avec l'IBAN pour le paiement (fermé,
 * plus modifiable) → validé
 * (par un membre du comité, jamais l'auteur) → payé (par la fonction Caissier-ère du comité). Un décompte envoyé peut être
 * renvoyé à son auteur pour correction (il redevient ouvert, les validations sont effacées).
 *
 * Archivage : un décompte payé est effacé (avec ses justificatifs) 10 ans après le paiement (`model:prune`).
 */
#[Fillable(['user_id', 'titre', 'statut', 'iban', 'titulaire_compte', 'envoye_le', 'valide_le', 'paye_le', 'paye_par', 'note_controle'])]
#[Hidden(['iban'])]
class Decompte extends Model
{
    use Journalise, Prunable;

    public const STATUTS = [
        'ouvert' => 'Ouvert',
        'envoye' => 'Envoyé – en contrôle',
        'valide' => 'Validé – à payer',
        'paye' => 'Payé',
    ];

    /** Nombre de validations du comité avant le paiement (1 depuis le 02.12.2026). */
    public const VALIDATIONS_REQUISES = 1;

    public const ANNEES_ARCHIVE = 10;

    public const DISQUE = 'local';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['iban' => 'encrypted', 'envoye_le' => 'datetime', 'valide_le' => 'datetime', 'paye_le' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function payeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paye_par');
    }

    /**
     * @return HasMany<LigneDecompte, $this>
     */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneDecompte::class)->with('groupe')->orderBy('date')->orderBy('id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function validateurs(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'validations_decompte')->withTimestamps();
    }

    public function estOuvert(): bool
    {
        return $this->statut === 'ouvert';
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    public function total(): float
    {
        return round((float) $this->lignes->sum('montant'), 2);
    }

    /**
     * L'auteur peut supprimer son décompte tant qu'il n'est pas envoyé ; l'administrateur à tout moment.
     */
    public function peutEtreSupprimePar(User $user): bool
    {
        return $user->estAdministrateur() || ($this->estOuvert() && $this->user_id === $user->id);
    }

    /**
     * Supprime le décompte, ses lignes et ses justificatifs (archivés dans le journal avant d'être effacés).
     */
    public function supprimerAvecJustificatifs(): void
    {
        DB::transaction(function (): void {
            foreach ($this->lignes as $ligne) {
                if ($ligne->justificatif) {
                    $ligne->archiverFichier('justificatif', self::DISQUE, $ligne->justificatif);
                }
                $ligne->delete();
            }

            $this->delete();
        });

        Storage::disk(self::DISQUE)->deleteDirectory($this->dossier());
    }

    public function dossier(): string
    {
        return 'defraiements/'.$this->id;
    }

    /**
     * Décomptes payés il y a plus de 10 ans : effacés chaque nuit.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::where('statut', 'paye')->where('paye_le', '<', now()->subYears(self::ANNEES_ARCHIVE));
    }

    protected function pruning(): void
    {
        Storage::disk(self::DISQUE)->deleteDirectory($this->dossier());
    }

    public function libelleJournal(): string
    {
        return 'Décompte « '.$this->titre.' » de '.($this->user?->nomComplet() ?? '?');
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return [
            'user_id' => 'Personne', 'titre' => 'Titre', 'statut' => 'Statut', 'iban' => 'IBAN', 'titulaire_compte' => 'Titulaire du compte', 'envoye_le' => 'Envoyé le', 'valide_le' => 'Validé le',
            'paye_le' => 'Payé le', 'paye_par' => 'Payé par', 'note_controle' => 'Note du contrôle',
        ];
    }
}
