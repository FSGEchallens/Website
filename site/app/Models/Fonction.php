<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Fonction au sein de la société :
 * - « comite » : les 5 fonctions officielles fixées par les statuts (clé fixe, ni créées ni supprimées) ;
 * - « commission » : créées par l'administrateur (Journalisme, Events, Webmaster, Coach J+S…).
 * Chaque fonction a 1 à n membres (ordre réglable) et un e-mail de fonction facultatif ; sans e-mail de fonction,
 * c'est l'e-mail société de la personne qui est affiché.
 */
#[Fillable(['type', 'cle', 'nom', 'email', 'ordre'])]
class Fonction extends Model
{
    use Journalise;

    public const TYPES = ['comite' => 'Comité', 'commission' => 'Commission'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ordre' => 'integer'];
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function membres(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'fonction_membre')->withPivot('ordre')->withTimestamps()
            ->orderByPivot('ordre')->orderBy('nom');
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeDuComite(Builder $query): void
    {
        $query->where('type', 'comite')->orderBy('ordre')->orderBy('id');
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeCommissions(Builder $query): void
    {
        $query->where('type', 'commission')->orderBy('ordre')->orderBy('nom');
    }

    public function estOfficielle(): bool
    {
        return $this->type === 'comite';
    }

    /**
     * E-mail affiché pour une personne de cette fonction : celui de la fonction, sinon son e-mail société.
     */
    public function emailPour(User $membre): ?string
    {
        return $this->email ?: $membre->email;
    }

    /**
     * Fonction officielle correspondant à un intitulé libre (« Présidente » → Président-e), ou null.
     */
    public static function cleOfficielle(string $intitule): ?string
    {
        $texte = Str::lower(Str::ascii($intitule));

        return match (true) {
            str_contains($texte, 'vice') => 'vice_presidence',
            str_contains($texte, 'presid') => 'presidence',
            str_contains($texte, 'caiss') || str_contains($texte, 'tresor') || str_contains($texte, 'financ') || str_contains($texte, 'compta') => 'caisse',
            str_contains($texte, 'secret') => 'secretariat',
            str_contains($texte, 'techn') => 'technique',
            default => null,
        };
    }

    public function libelleJournal(): string
    {
        return (self::TYPES[$this->type] ?? 'Fonction').' « '.$this->nom.' »';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return ['type' => 'Type', 'cle' => 'Clé', 'nom' => 'Nom', 'email' => 'E-mail de fonction', 'ordre' => 'Ordre'];
    }
}
