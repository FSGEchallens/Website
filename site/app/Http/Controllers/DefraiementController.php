<?php

namespace App\Http\Controllers;

use App\Models\Decompte;
use App\Models\LigneDecompte;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Défraiements : justificatifs (réservés à l'auteur, au comité et au/à la caissier·ère) et version à imprimer
 * du décompte (images des justificatifs intégrées ; le navigateur l'enregistre en PDF).
 */
class DefraiementController extends Controller
{
    public function justificatif(LigneDecompte $ligne): BinaryFileResponse
    {
        Gate::authorize('voir-decompte', $ligne->decompte);
        $disque = Storage::disk(Decompte::DISQUE);
        abort_unless($ligne->justificatif && $disque->exists($ligne->justificatif), 404);

        $pdf = str_ends_with($ligne->justificatif, '.pdf');

        return response()->file($disque->path($ligne->justificatif), [
            'Content-Type' => $pdf ? 'application/pdf' : 'image/jpeg',
            'Content-Disposition' => 'inline; filename="justificatif-'.$ligne->id.($pdf ? '.pdf' : '.jpg').'"',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function impression(Decompte $decompte): View
    {
        Gate::authorize('voir-decompte', $decompte);

        return view('defraiements.impression', ['decompte' => $decompte->load(['user', 'lignes', 'validateurs', 'payeur'])]);
    }
}
