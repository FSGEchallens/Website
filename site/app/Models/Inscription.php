<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Database\Factories\InscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inscription d'un participant à un cours. Sans durée : elle est reconduite chaque année jusqu'à la démission.
 * Statuts repris de l'ancien site (STATUTS). `cours_origine` garde le libellé de l'ancien site.
 */
#[Fillable(['participant_id', 'cours_id', 'cours_origine', 'statut', 'a_facturer', 'info_facturation', 'date_inscription', 'remarque', 'conditions_acceptees', 'benevolat_accepte'])]
class Inscription extends Model
{
    /** @use HasFactory<InscriptionFactory> */
    use HasFactory, Journalise;

    public const STATUTS = [
        'nouvelle' => 'Nouvelle',
        'en_attente' => 'En attente',
        'essai' => 'À l’essai',
        'inscrit' => 'Inscrit',
        'en_arret' => 'En arrêt',
        'demission' => 'Démission',
        'annule' => 'Annulée',
    ];

    /** Statuts « en cours ». */
    /** « À facturer » : valeur => libellé. « Oui - spécial » permet une info de facturation (rabais…). */
    public const FACTURATION = ['non' => 'Non', 'oui_normal' => 'Oui - normal', 'oui_special' => 'Oui - spécial'];

    public function libelleFacturation(): string
    {
        return self::FACTURATION[$this->a_facturer] ?? 'Non';
    }

    public function estAFacturer(): bool
    {
        return in_array($this->a_facturer, ['oui_normal', 'oui_special'], true);
    }

    public const STATUTS_ACTIFS = ['nouvelle', 'en_attente', 'essai', 'inscrit', 'en_arret'];

    /** Inscriptions terminées : pas chargées dans la gestion, sauf si on coche « Afficher aussi… ». */
    public const STATUTS_TERMINES = ['demission', 'annule'];

    /** Filtre par défaut de la gestion : les nouvelles inscriptions, à traiter. */
    public const STATUTS_PAR_DEFAUT = ['nouvelle'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_inscription' => 'datetime',
            'conditions_acceptees' => 'boolean',
            'benevolat_accepte' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Participant, $this>
     */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    /**
     * @return BelongsTo<Cours, $this>
     */
    public function cours(): BelongsTo
    {
        return $this->belongsTo(Cours::class);
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    public function libelleJournal(): string
    {
        return 'Inscription de '.($this->participant?->nomComplet() ?? '?').' ('.($this->cours?->groupe?->nom ?? $this->cours_origine ?? 'cours ?').')';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return [
            'participant_id' => 'Participant', 'cours_id' => 'Cours', 'cours_origine' => 'Cours (ancien site)', 'statut' => 'Statut',
            'a_facturer' => 'À facturer', 'info_facturation' => 'Info facturation', 'date_inscription' => 'Date d\'inscription', 'remarque' => 'Remarque',
            'conditions_acceptees' => 'Conditions acceptées', 'benevolat_accepte' => 'Bénévolat accepté',
        ];
    }
}
