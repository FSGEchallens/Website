<?php

namespace App\Http\Controllers;

use App\Services\ListeInscriptions;
use App\Support\EcrivainXlsx;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exports de la liste des inscriptions, telle qu'elle est affichée dans la gestion (filtres, colonnes et ordre
 * gardés en session). Si des lignes sont cochées, seules celles-ci sont exportées :
 * - xlsx : Excel ;
 * - csv : colonnes affichées (UTF-8 avec BOM, point-virgule, lisible par Excel) ;
 * - subsides : CSV pour les subventions J+S et cantonales (comité et administrateur) ;
 * - pdf : liste à imprimer (le navigateur l'enregistre en PDF).
 */
class ExportInscriptionsController extends Controller
{
    /** Colonnes du CSV des subsides (format à ajuster quand l'accès à la plateforme J+S sera disponible). */
    private const COLONNES_SUBSIDES = [
        'avs' => 'N° AVS', 'nom' => 'Nom', 'prenom' => 'Prénom', 'naissance' => 'Date de naissance',
        'rue' => 'Rue', 'numero' => 'N°', 'npa' => 'NPA', 'localite' => 'Localité',
        'groupe' => 'Groupe', 'cours' => 'Groupe / cours', 'statut' => 'Statut', 'no_fsg' => 'N° FSG',
    ];

    public function __invoke(Request $request, string $format, ListeInscriptions $liste): Response
    {
        $user = $request->user();
        abort_if($format === 'subsides' && ! $liste->voitTout($user), 403);

        $vue = session(ListeInscriptions::CLE_SESSION, []);
        $colonnes = array_values(array_intersect($vue['colonnes'] ?? array_keys(ListeInscriptions::COLONNES), array_keys(ListeInscriptions::COLONNES)));
        $selection = array_values(array_map('intval', (array) ($vue['selection'] ?? [])));
        $lignes = $liste->lignes($user, (array) ($vue['filtres'] ?? []), (array) ($vue['choix'] ?? []), (string) ($vue['recherche'] ?? ''),
            (string) ($vue['tri'] ?? 'date'), (string) ($vue['sens'] ?? 'desc'), $selection !== [] ? $selection : null,
            (bool) ($vue['avec_termines'] ?? false));
        $entetes = array_map(fn ($colonne) => ListeInscriptions::COLONNES[$colonne], $colonnes);
        $tableau = $lignes->map(fn (array $ligne) => array_map(fn ($colonne) => $ligne['valeurs'][$colonne] ?? '', $colonnes))->all();
        $nom = 'inscriptions-'.now()->format('Y-m-d');

        return match ($format) {
            'xlsx' => response()->download(EcrivainXlsx::ecrire($entetes, $tableau, 'Inscriptions'), $nom.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(),
            'csv' => $this->csv($entetes, $tableau, $nom.'.csv'),
            'subsides' => $this->csv(array_values(self::COLONNES_SUBSIDES), $lignes->map(function (array $ligne): array {
                $payeur = $ligne['inscription']->participant?->payeur;
                $valeurs = $ligne['valeurs'] + ['rue' => (string) $payeur?->rue, 'numero' => (string) $payeur?->numero,
                    'npa' => (string) $payeur?->npa, 'localite' => (string) $payeur?->localite];

                return array_map(fn ($colonne) => $valeurs[$colonne] ?? '', array_keys(self::COLONNES_SUBSIDES));
            })->all(), 'subsides-'.$nom.'.csv'),
            'pdf' => response()->view('inscriptions.liste-impression', ['entetes' => $entetes, 'tableau' => $tableau]),
            default => abort(404),
        };
    }

    /**
     * @param  array<int, string>  $entetes
     * @param  array<int, array<int, string>>  $tableau
     */
    private function csv(array $entetes, array $tableau, string $nomFichier): Response
    {
        return response()->streamDownload(function () use ($entetes, $tableau): void {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\xEF\xBB\xBF");
            fputcsv($sortie, $entetes, ';', '"', '');

            foreach ($tableau as $ligne) {
                // Une valeur commençant par = + - @ serait prise pour une formule par Excel.
                fputcsv($sortie, array_map(fn ($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'".$v : $v, $ligne), ';', '"', '');
            }

            fclose($sortie);
        }, $nomFichier, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
