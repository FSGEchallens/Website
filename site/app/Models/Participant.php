<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Models\Concerns\MajusculeInitiale;
use Database\Factories\ParticipantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Personne qui suit un cours : un enfant (payeur = représentant légal) ou l'adulte lui-même (`est_le_payeur`).
 * Le n° AVS est chiffré dans la base (clé APP_KEY) ; il n'est pas demandé pour le parents-enfants.
 */
#[Fillable([
    'payeur_id', 'est_le_payeur', 'prenom', 'nom', 'date_naissance', 'sexe', 'nationalite', 'langue_maternelle', 'avs', 'no_fsg', 'mobile', 'email',
    'droit_image', 'autorisation_soins', 'etudiant', 'carte_etudiant',
])]
#[Hidden(['avs'])]
class Participant extends Model
{
    /** Cartes d'apprenti·e / étudiant·e : disque et dossier (privés). */
    public const DISQUE_CARTES = 'local';

    public const DOSSIER_CARTES = 'cartes-etudiant';

    /** @use HasFactory<ParticipantFactory> */
    use HasFactory, Journalise, MajusculeInitiale;

    /** Champs qui commencent toujours par une majuscule. */
    public const CHAMPS_MAJUSCULE = ['prenom', 'nom'];

    /** Âge de la majorité : en dessous, un représentant légal est obligatoire (même dans un cours adulte « dès 16 ans »). */
    public const MAJORITE = 18;

    /** Sexe (valeurs de l'importation Jeunesse+Sport) : valeur => libellé. */
    public const SEXES = ['f' => 'Féminin', 'h' => 'Masculin'];

    /** Nationalité (valeurs J+S) : valeur => libellé. */
    public const NATIONALITES = ['CH' => 'Suisse', 'LI' => 'Liechtenstein', 'autre' => 'Autre'];

    /** Langue maternelle (valeurs J+S) : valeur => libellé. */
    public const LANGUES = ['FR' => 'Français', 'DE' => 'Allemand', 'IT' => 'Italien', 'autre' => 'Autre'];

    /** Longueurs maximales de l'importation J+S (prénom et nom). */
    public const LONGUEUR_NOM = 50;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'est_le_payeur' => 'boolean',
            'date_naissance' => 'date',
            'avs' => 'encrypted',
            'droit_image' => 'boolean',
            'autorisation_soins' => 'boolean',
            'etudiant' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Payeur, $this>
     */
    public function payeur(): BelongsTo
    {
        return $this->belongsTo(Payeur::class);
    }

    /**
     * @return HasMany<Inscription, $this>
     */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class);
    }

    public function nomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    public function age(): ?int
    {
        return $this->date_naissance?->age;
    }

    public function estMineur(): bool
    {
        return $this->age() !== null && $this->age() < self::MAJORITE;
    }

    /**
     * N° AVS masqué pour l'affichage (« 756.••••.••••.12 »).
     */
    public function avsMasque(): ?string
    {
        return $this->avs ? substr($this->avs, 0, 4).'••••.••••.'.substr($this->avs, -2) : null;
    }

    public function libelleJournal(): string
    {
        return 'Participant « '.$this->nomComplet().' »';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return [
            'payeur_id' => 'Payeur', 'est_le_payeur' => 'Est le payeur', 'prenom' => 'Prénom', 'nom' => 'Nom',
            'date_naissance' => 'Date de naissance', 'sexe' => 'Sexe', 'nationalite' => 'Nationalité', 'langue_maternelle' => 'Langue maternelle', 'avs' => 'N° AVS', 'no_fsg' => 'N° FSG', 'mobile' => 'Mobile',
            'email' => 'E-mail', 'droit_image' => 'Droit à l\'image', 'autorisation_soins' => 'Autorisation de soins', 'etudiant' => 'Étudiant·e', 'carte_etudiant' => 'Carte d\'apprenti·e / étudiant·e',
        ];
    }
}
