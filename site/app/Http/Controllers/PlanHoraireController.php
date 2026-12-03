<?php

namespace App\Http\Controllers;

use App\Services\PlanHoraire;
use App\Support\EcrivainDocx;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Plan horaire de la semaine (occupation des salles), construit à partir de la gestion des groupes.
 * - « ?impression=1 » : version seule, en A4 paysage, à imprimer ou enregistrer en PDF ;
 * - « ?format=docx » : document Word en A4 paysage.
 */
class PlanHoraireController extends Controller
{
    public function __invoke(Request $request, PlanHoraire $plan): Response
    {
        $donnees = $plan->construire();

        if ($request->query('format') === 'docx') {
            return $this->word($donnees);
        }

        return response()->view($request->boolean('impression') ? 'plan-horaire.impression' : 'plan-horaire.index', ['plan' => $donnees]);
    }

    /**
     * @param  array{jours: array<int, string>, colonnes: array<int, array<int, array<string, mixed>>>, lignes: int}  $plan
     */
    private function word(array $plan): Response
    {
        $lignes = [];

        for ($ligne = 0; $ligne < $plan['lignes']; $ligne++) {
            $lignes[] = array_map(function (int $jour) use ($plan, $ligne): array {
                $creneau = $plan['colonnes'][$jour][$ligne] ?? null;

                if ($creneau === null) {
                    return [];
                }

                $paragraphes = [[['texte' => $creneau['horaire'].($creneau['salles'] ? ' ' : '')], ['texte' => (string) $creneau['salles'], 'gras' => true]]];
                $paragraphes[] = [['texte' => $creneau['titre']]];

                foreach ($creneau['moniteurs'] as $moniteur) {
                    $paragraphes[] = [['texte' => $moniteur]];
                }

                foreach ($creneau['aides'] as $aide) {
                    $paragraphes[] = [['texte' => $aide.' (aide)']];
                }

                if ($creneau['remarque']) {
                    $paragraphes[] = [['texte' => mb_strtoupper($creneau['remarque']), 'couleur' => 'E00000']];
                }

                return $paragraphes;
            }, array_keys($plan['jours']));
        }

        $titre = 'FSG Echallens – Plan horaire ('.now()->timezone('Europe/Zurich')->format('d.m.Y').')';
        $fichier = EcrivainDocx::ecrireTableau($titre, array_values($plan['jours']), $lignes);

        return response()->download($fichier, 'plan-horaire-'.now()->format('Y-m-d').'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend();
    }
}
