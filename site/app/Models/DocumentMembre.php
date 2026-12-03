<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\Journalise;
use Database\Factories\DocumentMembreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Information à télécharger de l'espace membre : titre, descriptif (éditeur), lien et/ou PDF.
 * Le PDF est stocké hors du dossier public (storage/app/private/documents-membres) et n'est servi
 * qu'aux membres connectés.
 */
#[Fillable(['titre', 'description', 'lien', 'role_minimal'])]
class DocumentMembre extends Model
{
    /** @use HasFactory<DocumentMembreFactory> */
    use HasFactory, Journalise;

    public const DISQUE = 'local';

    public const DOSSIER = 'documents-membres';

    protected $table = 'documents_membres';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ordre' => 'integer'];
    }

    /**
     * @param  Builder<DocumentMembre>  $query
     */
    public function scopeDansLOrdre(Builder $query): void
    {
        $query->orderBy('ordre')->orderByDesc('id');
    }

    /** Rubriques de l'espace membre : titre de la page. */
    public const RUBRIQUES = ['informations' => 'Informations à télécharger', 'aide' => 'Aide'];

    /**
     * @param  Builder<DocumentMembre>  $query
     */
    public function scopeDeLaRubrique(Builder $query, string $rubrique): void
    {
        $query->where('rubrique', $rubrique);
    }

    /**
     * Niveau minimal pour voir le document (membre par défaut).
     */
    public function roleMinimal(): Role
    {
        return Role::tryFrom((string) $this->role_minimal) ?? Role::Membre;
    }

    public function estVisiblePar(?User $user): bool
    {
        return $user !== null && $user->aAuMoins($this->roleMinimal());
    }

    public function cheminFichier(): ?string
    {
        return $this->fichier === null ? null : self::DOSSIER.'/'.basename($this->fichier);
    }

    public function libelleJournal(): string
    {
        return ($this->rubrique === 'aide' ? 'Guide d’aide' : 'Information à télécharger').' « '.$this->titre.' »';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return ['titre' => 'Titre', 'description' => 'Descriptif', 'lien' => 'Lien', 'fichier' => 'Fichier PDF', 'nom_fichier' => 'Nom du fichier', 'ordre' => 'Ordre', 'role_minimal' => 'Visible par', 'rubrique' => 'Rubrique'];
    }
}
