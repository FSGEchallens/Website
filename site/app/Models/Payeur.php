<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Models\Concerns\MajusculeInitiale;
use Database\Factories\PayeurFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Payeur : l'adulte inscrit lui-même, ou le représentant légal d'un enfant. C'est l'adresse de facturation.
 * (Pas de compte de connexion pour le moment.)
 */
#[Fillable(['prenom', 'nom', 'mobile', 'email', 'rue', 'numero', 'npa', 'localite', 'pays', 'date_naissance'])]
class Payeur extends Model
{
    /** @use HasFactory<PayeurFactory> */
    use HasFactory, Journalise, MajusculeInitiale;

    /** Champs qui commencent toujours par une majuscule. */
    public const CHAMPS_MAJUSCULE = ['prenom', 'nom', 'rue', 'localite'];

    /** Longueurs maximales de l'adresse, alignées sur l'importation Jeunesse+Sport. */
    public const LONGUEURS = ['rue' => 60, 'numero' => 10, 'npa' => 10, 'localite' => 40];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['date_naissance' => 'date'];
    }

    /**
     * @return HasMany<Participant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    public function nomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    public function adresse(): string
    {
        return collect([trim($this->rue.' '.$this->numero), trim($this->npa.' '.$this->localite)])->filter()->implode(', ');
    }

    public function libelleJournal(): string
    {
        return 'Payeur « '.$this->nomComplet().' »';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return [
            'prenom' => 'Prénom', 'nom' => 'Nom', 'mobile' => 'Mobile', 'email' => 'E-mail',
            'rue' => 'Rue', 'numero' => 'N°', 'npa' => 'NPA', 'localite' => 'Localité', 'pays' => 'Pays', 'date_naissance' => 'Date de naissance',
        ];
    }
}
