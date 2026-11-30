<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Support\MenuGroupes;
use Database\Factories\GroupeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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

    public const DISQUE = 'local';

    public const DOSSIER = 'groupes';

    public const PHOTOS_MAX = 10;

    public const LOGOS_PRESENTATION_MAX = 5;

    /** Délai entre deux photos du diaporama, en secondes. */
    public const DELAI_MIN = 1;

    public const DELAI_MAX = 10;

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

    /**
     * Identifiants des moniteurs des cours actifs du groupe (et de leurs sessions).
     *
     * @return array<int, int>
     */
    public function idsMoniteurs(): array
    {
        return $this->cours()->where('actif', true)->with('sessions')->get()
            ->flatMap(fn (Cours $c) => [...$c->idsMoniteurs(), ...$c->sessions->flatMap(fn (SessionCours $s) => $s->idsMoniteurs())->all()])
            ->unique()->values()->all();
    }

    /**
     * Groupes dont ce membre est moniteur (cours actifs ou sessions), dans l'ordre du site.
     *
     * @return Collection<int, Groupe>
     */
    public static function dontMoniteur(User $membre): Collection
    {
        return static::dansLOrdre()->with(['cours' => fn ($q) => $q->where('actif', true)->with('sessions')])->get()
            ->filter(fn (Groupe $g) => $g->cours->contains(
                fn (Cours $c) => in_array($membre->id, $c->idsMoniteurs(), true)
                    || $c->sessions->contains(fn (SessionCours $s) => in_array($membre->id, $s->idsMoniteurs(), true))
            ))->values();
    }

    public function urlPhoto(int $index, bool $miniature = false): ?string
    {
        $nom = $this->photos[$index] ?? null;

        return $nom === null ? null : route('groupes.photo', array_filter([
            'groupe' => $this->id, 'index' => $index, 'miniature' => $miniature ? 1 : null, 'v' => substr(md5((string) $nom), 0, 8),
        ], fn ($valeur) => $valeur !== null));
    }

    public function urlLogoPresentation(int $index): ?string
    {
        $nom = $this->logos_presentation[$index] ?? null;

        return $nom === null ? null : route('groupes.logo-presentation', ['groupe' => $this->id, 'index' => $index, 'v' => substr(md5((string) $nom), 0, 8)]);
    }

    public function urlLogo(): ?string
    {
        return $this->logo === null ? null : route('groupes.logo', ['groupe' => $this->id, 'v' => substr(md5($this->logo), 0, 8)]);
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
            'photos' => 'array',
            'delai_diaporama' => 'integer',
            'logos_presentation' => 'array',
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
            'infos_tarif' => 'Informations du tarif', 'logo' => 'Logo', 'photos' => 'Photos', 'delai_diaporama' => 'Délai du diaporama (s)', 'logos_presentation' => 'Logos sous la présentation', 'ordre' => 'Ordre', 'visible' => 'Affiché',
        ];
    }
}
