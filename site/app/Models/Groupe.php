<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Support\MenuGroupes;
use Database\Factories\GroupeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Groupe de gym (ex. « Enfantine », « Agrès kids concours ») : page publique, âge, tarif…
 * Il est composé de cours (en général un par créneau hebdomadaire).
 */
#[Fillable(['nom', 'slug', 'categorie', 'description', 'age', 'prerequis', 'concours', 'prix', 'infos_tarif', 'visible'])]
class Groupe extends Model
{
    /** @use HasFactory<GroupeFactory> */
    use HasFactory, Journalise;

    /** Catégories pour le menu « Les groupes ». */
    public const CATEGORIES = ['parents-enfants' => 'Parents-enfants', 'jeunesse' => 'Jeunesse', 'adulte' => 'Adulte'];

    /**
     * Le menu « Les groupes » est en cache : il est reconstruit après chaque modification.
     */
    protected static function booted(): void
    {
        static::saved(fn () => MenuGroupes::vider());
        static::deleted(fn () => MenuGroupes::vider());
    }

    /**
     * Prix lisible : « CHF 250.– » (ou « CHF 172.50 »), null s'il n'est pas indiqué.
     */
    public function prixFormate(): ?string
    {
        if ($this->prix === null) {
            return null;
        }

        $montant = (float) $this->prix;

        return 'CHF '.(fmod($montant, 1.0) === 0.0 ? number_format($montant, 0, '.', '\'').'.–' : number_format($montant, 2, '.', '\''));
    }

    /**
     * Texte sans mise en forme (pour les cartes et le menu), ex. l'âge.
     */
    public static function texteSimple(?string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>'], ' ', (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    public function libelleCategorie(): ?string
    {
        return self::CATEGORIES[$this->categorie] ?? null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prix' => 'decimal:2',
            'ordre' => 'integer',
            'visible' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Cours, $this>
     */
    public function cours(): HasMany
    {
        return $this->hasMany(Cours::class)->orderBy('ordre')->orderBy('id');
    }

    /**
     * @param  Builder<Groupe>  $query
     */
    public function scopeDansLOrdre(Builder $query): void
    {
        $query->orderBy('ordre')->orderBy('id');
    }

    /**
     * Adresse de page libre tirée du nom (ex. « agres-kids-plaisir », sinon « agres-kids-plaisir-2 »…).
     */
    public static function slugLibre(string $nom): string
    {
        $base = Str::slug($nom) ?: 'groupe';
        $slug = $base;

        for ($numero = 2; static::where('slug', $slug)->exists(); $numero++) {
            $slug = $base.'-'.$numero;
        }

        return $slug;
    }

    public function libelleJournal(): string
    {
        return 'Groupe « '.$this->nom.' »';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return [
            'nom' => 'Nom', 'slug' => 'Adresse de la page', 'categorie' => 'Catégorie', 'description' => 'Description',
            'age' => 'Âge', 'prerequis' => 'Prérequis', 'concours' => 'Concours et manifestations', 'prix' => 'Prix',
            'infos_tarif' => 'Informations du tarif', 'ordre' => 'Ordre', 'visible' => 'Affiché',
        ];
    }
}
