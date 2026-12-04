<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Database\Factories\InscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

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

    /**
     * Changements de statut permis (statut actuel => statuts proposés). Un statut inconnu (ancien site) peut tout.
     */
    public const TRANSITIONS = [
        'nouvelle' => ['en_attente', 'essai', 'annule'],
        'en_attente' => ['essai', 'annule'],
        'essai' => ['inscrit', 'annule'],
        'inscrit' => ['en_arret', 'demission'],
        'en_arret' => ['inscrit', 'demission'],
        'demission' => ['inscrit'],
        'annule' => ['nouvelle'],
    ];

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

    /** Départ annoncé par la famille (« Modifier mes inscriptions ») : statut actuel => nouveau statut. */
    public const DEPARTS = [
        'nouvelle' => 'annule', 'en_attente' => 'annule', 'essai' => 'annule',
        'inscrit' => 'demission', 'en_arret' => 'demission',
    ];

    /** Statuts « en cours ». */
    public const STATUTS_ACTIFS = ['nouvelle', 'en_attente', 'essai', 'inscrit', 'en_arret'];

    /** Inscriptions terminées : pas chargées dans la gestion, sauf si on coche « Afficher aussi… ». */
    public const STATUTS_TERMINES = ['demission', 'annule'];

    /** Filtre par défaut de la gestion : les nouvelles inscriptions, à traiter. */
    public const STATUTS_PAR_DEFAUT = ['nouvelle'];

    protected static function booted(): void
    {
        static::updated(fn (Inscription $inscription) => HistoriqueInscription::noter($inscription));
    }

    /**
     * Statuts proposés pour cette inscription : le statut actuel (enregistré) et ceux permis depuis celui-ci,
     * dans l'ordre de STATUTS.
     *
     * @return array<string, string>
     */
    public function statutsPossibles(): array
    {
        $actuel = (string) ($this->getRawOriginal('statut') ?? $this->statut);
        $permis = self::TRANSITIONS[$actuel] ?? array_keys(self::STATUTS);

        return array_filter(self::STATUTS, fn ($libelle, $cle) => $cle === $actuel || in_array($cle, $permis, true), ARRAY_FILTER_USE_BOTH);
    }

    public function peutPasserA(string $statut): bool
    {
        return array_key_exists($statut, $this->statutsPossibles());
    }

    /**
     * Change le statut (sans enregistrer). Passer à « Inscrit » met toujours « À facturer » à « Oui - normal ».
     */
    public function changerStatut(string $statut): void
    {
        if ($statut !== $this->statut && $statut === 'inscrit') {
            $this->a_facturer = 'oui_normal';
            $this->info_facturation = null;
        }

        $this->statut = $statut;
    }

    /**
     * Adresses des moniteurs responsables du cours et de ses sessions (e-mail privé, sinon société),
     * à défaut l'adresse de contact du club.
     *
     * @return Collection<int, string>
     */
    public function adressesMoniteursResponsables(): Collection
    {
        $cours = $this->cours;
        $ids = $cours === null ? collect() : collect([$cours->idsMoniteursPrincipaux(), ...$cours->sessions->map->idsMoniteursPrincipaux()])->flatten()->unique();
        $adresses = User::whereIn('id', $ids)->get()->map(fn (User $moniteur) => $moniteur->email_prive ?: $moniteur->email)->filter()->unique()->values();

        return $adresses->isNotEmpty() ? $adresses : collect([(string) config('site.email_contact')]);
    }

    /**
     * Changements de statut et de « À facturer », du plus récent au plus ancien.
     *
     * @return HasMany<HistoriqueInscription, $this>
     */
    public function historique(): HasMany
    {
        return $this->hasMany(HistoriqueInscription::class)->latest('created_at')->latest('id');
    }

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
