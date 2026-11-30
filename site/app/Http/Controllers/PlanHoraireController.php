<?php

namespace App\Http\Controllers;

use App\Services\PlanHoraire;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Plan horaire de la semaine (occupation des salles par les cours), construit à partir de la gestion des groupes.
 * « ?impression=1 » : version seule, en A4 paysage, à imprimer ou enregistrer en PDF.
 */
class PlanHoraireController extends Controller
{
    public function __invoke(Request $request, PlanHoraire $plan): View
    {
        return view($request->boolean('impression') ? 'plan-horaire.impression' : 'plan-horaire.index', ['plan' => $plan->construire()]);
    }
}
