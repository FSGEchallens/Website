<?php

namespace App\Models;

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
#[Fillable(['titre', 'description', 'lien'])]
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

    public function cheminFichier(): ?string
    {
        return $this->fichier === null ? null : self::DOSSIER.'/'.basename($this->fichier);
    }

    public function libelleJournal(): string
    {
        return 'Information à télécharger « '.$this->titre.' »';
    }

    /**
     * @return array<string, string>
     */
    public static function libellesChampsJournal(): array
    {
        return ['titre' => 'Titre', 'description' => 'Descriptif', 'lien' => 'Lien', 'fichier' => 'Fichier PDF', 'nom_fichier' => 'Nom du fichier', 'ordre' => 'Ordre'];
    }
}
