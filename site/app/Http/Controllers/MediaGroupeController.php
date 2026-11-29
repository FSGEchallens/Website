<?php

namespace App\Http\Controllers;

use App\Models\Groupe;
use App\Services\MediasGroupe;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sert le logo, les photos et les logos sous la présentation d'un groupe. Ceux d'un groupe masqué ne sont visibles que par le comité.
 */
class MediaGroupeController extends Controller
{
    public function photo(Request $request, Groupe $groupe, int $index, MediasGroupe $medias): BinaryFileResponse
    {
        $this->verifierAcces($groupe);
        $chemin = $medias->cheminPhoto($groupe, $index, $request->boolean('miniature'));

        abort_if($chemin === null, 404);

        return $this->fichier($chemin, 'image/jpeg');
    }

    public function logo(Groupe $groupe, MediasGroupe $medias): BinaryFileResponse
    {
        $this->verifierAcces($groupe);
        $chemin = $medias->cheminLogo($groupe);

        abort_if($chemin === null, 404);

        return $this->fichier($chemin, 'image/png');
    }

    public function logoPresentation(Groupe $groupe, int $index, MediasGroupe $medias): BinaryFileResponse
    {
        $this->verifierAcces($groupe);
        $chemin = $medias->cheminLogoPresentation($groupe, $index);

        abort_if($chemin === null, 404);

        return $this->fichier($chemin, 'image/png');
    }

    private function verifierAcces(Groupe $groupe): void
    {
        abort_unless($groupe->visible || (auth()->user()?->can('gerer-cours') ?? false), 404);
    }

    private function fichier(string $chemin, string $type): BinaryFileResponse
    {
        return response()->file($chemin, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
