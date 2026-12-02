<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Réglage simple du site (clé => valeur), modifiable par le comité. Ex. « defraiement.prix_km » = « 0.70 ».
 */
#[Fillable(['cle', 'valeur'])]
class Parametre extends Model
{
    use Journalise;

    protected $table = 'parametres';

    public const LIBELLES = [
        'defraiement.forfait_cours' => 'Forfait par jour de cours (CHF)',
        'defraiement.forfait_arbitrage' => 'Forfait par jour d’arbitrage (CHF)',
        'defraiement.prix_km' => 'Prix du kilomètre (CHF)',
        'defraiement.caissier_id' => 'Caissier·ère (paie les décomptes)',
    ];

    public static function valeur(string $cle, ?string $parDefaut = null): ?string
    {
        return static::where('cle', $cle)->value('valeur') ?? $parDefaut;
    }

    public static function nombre(string $cle, float $parDefaut = 0.0): float
    {
        return (float) (static::valeur($cle) ?? $parDefaut);
    }

    public static function definir(string $cle, ?string $valeur): void
    {
        $parametre = static::firstOrNew(['cle' => $cle]);
        $parametre->valeur = $valeur;
        $parametre->save();
    }

    public function libelleJournal(): string
    {
        return 'Paramètre « '.(self::LIBELLES[$this->cle] ?? $this->cle).' »';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return ['cle' => 'Clé', 'valeur' => 'Valeur'];
    }
}
