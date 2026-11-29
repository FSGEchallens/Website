<?php

namespace App\Services;

use App\Models\Groupe;
use App\Support\TraitementImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Logo et photos d'un groupe, stockés hors du dossier public (storage/app/private/groupes).
 * - Photos : 1600 px et miniature 480 px, en JPEG sans métadonnées (ni EXIF ni GPS).
 * - Logo : réduit à 400 × 400 au maximum et réencodé en PNG (transparence conservée).
 * Un fichier remplacé ou retiré est archivé dans le journal avant d'être supprimé.
 */
class MediasGroupe
{
    private const TAILLE = 1600;

    private const TAILLE_MINIATURE = 480;

    private const LOGO_MAX = 400;

    public function enregistrerPhoto(Groupe $groupe, string $cheminSource): string
    {
        $photo = TraitementImage::versJpeg($cheminSource, self::TAILLE, 'nouvellesPhotosGroupe');
        $miniature = TraitementImage::versJpeg($cheminSource, self::TAILLE_MINIATURE, 'nouvellesPhotosGroupe', 75);

        $nom = 'groupe-'.(Str::slug(Str::limit($groupe->nom, 40, '')) ?: 'photo').'-'.Str::lower(Str::random(6)).'.jpg';
        $disque = Storage::disk(Groupe::DISQUE);
        $disque->put(Groupe::DOSSIER.'/'.$nom, $photo);
        $disque->put(Groupe::DOSSIER.'/'.self::nomMiniature($nom), $miniature);

        return $nom;
    }

    public function supprimerPhoto(Groupe $groupe, string $nom): void
    {
        $nom = basename($nom);
        $groupe->archiverFichier('photos', Groupe::DISQUE, Groupe::DOSSIER.'/'.$nom);
        Storage::disk(Groupe::DISQUE)->delete([Groupe::DOSSIER.'/'.$nom, Groupe::DOSSIER.'/'.self::nomMiniature($nom)]);
    }

    /**
     * Enregistre le logo (PNG, transparence conservée), retire l'ancien et renvoie le nom du fichier.
     */
    public function enregistrerLogo(Groupe $groupe, UploadedFile $fichier): string
    {
        $image = @imagecreatefromstring((string) file_get_contents($fichier->getRealPath()));

        if ($image === false) {
            throw ValidationException::withMessages(['logoGroupe' => 'Cette image ne peut pas être lue. Essayez avec un fichier PNG ou JPEG.']);
        }

        $largeur = imagesx($image);
        $hauteur = imagesy($image);
        $echelle = min(1, self::LOGO_MAX / $largeur, self::LOGO_MAX / $hauteur);
        $nouvelleLargeur = max(1, (int) round($largeur * $echelle));
        $nouvelleHauteur = max(1, (int) round($hauteur * $echelle));

        $logo = imagecreatetruecolor($nouvelleLargeur, $nouvelleHauteur);
        imagealphablending($logo, false);
        imagesavealpha($logo, true);
        imagefill($logo, 0, 0, (int) imagecolorallocatealpha($logo, 255, 255, 255, 127));
        imagecopyresampled($logo, $image, 0, 0, 0, 0, $nouvelleLargeur, $nouvelleHauteur, $largeur, $hauteur);

        ob_start();
        imagepng($logo, null, 9);
        $png = (string) ob_get_clean();

        $this->supprimerLogo($groupe);

        $nom = 'logo-'.(Str::slug(Str::limit($groupe->nom, 40, '')) ?: 'groupe').'-'.Str::lower(Str::random(6)).'.png';
        Storage::disk(Groupe::DISQUE)->put(Groupe::DOSSIER.'/'.$nom, $png);

        return $nom;
    }

    public function supprimerLogo(Groupe $groupe): void
    {
        if ($groupe->logo === null) {
            return;
        }

        $groupe->archiverFichier('logo', Groupe::DISQUE, Groupe::DOSSIER.'/'.basename($groupe->logo));
        Storage::disk(Groupe::DISQUE)->delete(Groupe::DOSSIER.'/'.basename($groupe->logo));
    }

    public function cheminPhoto(Groupe $groupe, int $index, bool $miniature = false): ?string
    {
        $nom = $groupe->photos[$index] ?? null;

        if ($nom === null) {
            return null;
        }

        $disque = Storage::disk(Groupe::DISQUE);
        $nom = basename($nom);

        foreach ($miniature ? [self::nomMiniature($nom), $nom] : [$nom] as $candidat) {
            if ($disque->exists(Groupe::DOSSIER.'/'.$candidat)) {
                return $disque->path(Groupe::DOSSIER.'/'.$candidat);
            }
        }

        return null;
    }

    public function cheminLogo(Groupe $groupe): ?string
    {
        $chemin = $groupe->logo ? Groupe::DOSSIER.'/'.basename($groupe->logo) : null;

        return $chemin !== null && Storage::disk(Groupe::DISQUE)->exists($chemin) ? Storage::disk(Groupe::DISQUE)->path($chemin) : null;
    }

    public static function nomMiniature(string $nom): string
    {
        return preg_replace('/\.jpg$/', '_miniature.jpg', $nom) ?? $nom;
    }
}
