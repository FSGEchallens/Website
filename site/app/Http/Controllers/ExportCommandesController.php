<?php

namespace App\Http\Controllers;

use App\Models\Commande;
use App\Models\Vente;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export des commandes payées d'une vente en CSV, lisible directement par Excel
 * (UTF-8 avec BOM, séparateur point-virgule). Réservé au comité et à l'administrateur.
 */
class ExportCommandesController extends Controller
{
    public function __invoke(Vente $vente): StreamedResponse
    {
        $commandes = $vente->commandes()->where('statut', Commande::PAYEE)->oldest('payee_le')->get();
        $nomFichier = 'commandes-'.$vente->slug.'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($commandes): void {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\xEF\xBB\xBF");
            fputcsv($sortie, ['Référence', 'Prénom', 'Nom', 'E-mail', 'Quantité', 'Montant (CHF)', 'Payée le', 'Lien envoyé le'], ';', '"', '');

            foreach ($commandes as $commande) {
                fputcsv($sortie, [
                    $commande->reference,
                    $commande->prenom,
                    $commande->nom,
                    $commande->email,
                    $commande->quantite,
                    number_format((float) $commande->montant, 2, '.', ''),
                    $commande->payee_le?->timezone('Europe/Zurich')->format('d.m.Y H:i'),
                    $commande->lien_envoye_le?->timezone('Europe/Zurich')->format('d.m.Y H:i'),
                ], ';', '"', '');
            }

            fclose($sortie);
        }, $nomFichier, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
