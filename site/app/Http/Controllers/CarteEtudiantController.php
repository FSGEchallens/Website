<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Services\ListeInscriptions;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Carte d'apprenti·e / étudiant·e d'un gymnaste : visible seulement par ceux qui voient l'inscription
 * (comité, moniteur responsable du cours).
 */
class CarteEtudiantController extends Controller
{
    public function __invoke(int $inscription, ListeInscriptions $liste): BinaryFileResponse
    {
        $participant = $liste->requete(auth()->user())->findOrFail($inscription)->participant;
        $chemin = $participant?->carte_etudiant;
        $disque = Storage::disk(Participant::DISQUE_CARTES);
        abort_unless($chemin && $disque->exists($chemin), 404);

        $pdf = str_ends_with($chemin, '.pdf');

        return response()->file($disque->path($chemin), [
            'Content-Type' => $pdf ? 'application/pdf' : 'image/jpeg',
            'Content-Disposition' => 'inline; filename="carte-'.$participant->id.($pdf ? '.pdf' : '.jpg').'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
