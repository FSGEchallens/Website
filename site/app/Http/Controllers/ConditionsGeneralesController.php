<?php

namespace App\Http\Controllers;

use App\Livewire\Site\DocumentConditions;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * PDF public des conditions générales (lien depuis le formulaire d'inscription et l'e-mail de confirmation).
 */
class ConditionsGeneralesController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        $disque = Storage::disk(DocumentConditions::DISQUE);
        abort_unless($disque->exists(DocumentConditions::CHEMIN), 404);

        return response()->file($disque->path(DocumentConditions::CHEMIN), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="FSG-Echallens-Conditions-generales.pdf"',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
