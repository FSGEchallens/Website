<?php

namespace App\Http\Controllers;

use App\Models\DocumentMembre;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sert le PDF d'une information à télécharger, uniquement aux membres connectés (route protégée).
 */
class DocumentMembreController extends Controller
{
    public function __invoke(DocumentMembre $document): BinaryFileResponse
    {
        abort_unless($document->estVisiblePar(auth()->user()), 403);

        $chemin = $document->cheminFichier();

        abort_if($chemin === null || ! Storage::disk(DocumentMembre::DISQUE)->exists($chemin), 404);

        $nom = str_replace(['"', "\r", "\n"], '', $document->nom_fichier ?: basename($chemin));

        return response()->file(Storage::disk(DocumentMembre::DISQUE)->path($chemin), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nom.'"',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
