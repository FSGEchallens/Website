<?php

namespace App\Services;

use App\Models\Vente;
use App\Support\TraitementImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Photo du produit d'une vente : réduite à 1600 px, en JPEG sans métadonnées (ni EXIF ni GPS),
 * stockée hors du dossier public (storage/app/private/ventes). L'ancienne photo est archivée dans le journal.
 */
class PhotoVente
{
    private const TAILLE = 1600;

    public function enregistrer(Vente $vente, string $cheminSource): string
    {
        $photo = TraitementImage::versJpeg($cheminSource, self::TAILLE, 'photo');

        $this->supprimer($vente);

        $nom = 'vente-'.(Str::slug(Str::limit($vente->titre, 40, '')) ?: 'photo').'-'.Str::lower(Str::random(6)).'.jpg';
        Storage::disk(Vente::DISQUE)->put(Vente::DOSSIER.'/'.$nom, $photo);

        return $nom;
    }

    public function supprimer(Vente $vente): void
    {
        if ($vente->photo === null) {
            return;
        }

        $chemin = Vente::DOSSIER.'/'.basename($vente->photo);
        $vente->archiverFichier('photo', Vente::DISQUE, $chemin);
        Storage::disk(Vente::DISQUE)->delete($chemin);
    }

    public function chemin(Vente $vente): ?string
    {
        $chemin = $vente->photo ? Vente::DOSSIER.'/'.basename($vente->photo) : null;

        return $chemin !== null && Storage::disk(Vente::DISQUE)->exists($chemin) ? Storage::disk(Vente::DISQUE)->path($chemin) : null;
    }
}
