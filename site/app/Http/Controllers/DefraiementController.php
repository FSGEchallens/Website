<?php

namespace App\Http\Controllers;

use App\Models\Decompte;
use App\Models\LigneDecompte;
use App\Services\PdfDecompte;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Défraiements : justificatifs (réservés à l'auteur, au comité et au/à la caissier·ère) et PDF du décompte
 * pour la comptabilité (justificatifs intégrés).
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

    /**
     * PDF pour la comptabilité : récapitulatif puis justificatifs intégrés (images et pages des PDF).
     */
    public function pdf(Decompte $decompte, PdfDecompte $generateur): Response
    {
        Gate::authorize('voir-decompte', $decompte);
        // « 2026-12-02 - Défraiement - Léa Monitrice - Défraiements automne 2026.pdf » (date du jour en premier pour le tri).
        // Caractères interdits dans un nom de fichier (Windows) : remplacés par une espace.
        $nettoyer = fn (string $texte) => trim((string) preg_replace('#[\\\\/:*?"<>|\r\n]+#', ' ', $texte));
        $nom = $nettoyer(now()->timezone('Europe/Zurich')->format('Y-m-d').' - Défraiement - '.$decompte->user?->nomComplet().' - '.$decompte->titre).'.pdf';

        return response($generateur->generer($decompte), 200, [
            'Content-Type' => 'application/pdf',
            // Nom avec accents (filename*) et sans accents pour les anciens navigateurs.
            'Content-Disposition' => HeaderUtils::makeDisposition(request()->boolean('telecharger') ? 'attachment' : 'inline', $nom, Str::ascii($nom)),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
