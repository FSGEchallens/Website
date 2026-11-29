<?php

namespace App\Http\Controllers;

use App\Models\BlocContenu;
use App\Models\Cours;
use App\Models\Groupe;
use App\Models\Salle;
use App\Models\SessionCours;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;

/**
 * Pages publiques des groupes : vue d'ensemble par catégorie, page d'un groupe (description, horaires,
 * lieux, moniteurs, tarif) et tarifs. Les groupes masqués ne sont visibles que par le comité.
 */
class GroupeController extends Controller
{
    public function index(): View
    {
        $groupes = Groupe::where('visible', true)->dansLOrdre()
            ->with(['cours' => fn ($q) => $q->where('actif', true)->with('sessions')])
            ->get();

        return view('groupes.index', [
            'categories' => collect(Groupe::CATEGORIES)
                ->map(fn (string $libelle, string $cle) => ['cle' => $cle, 'libelle' => $libelle, 'groupes' => $groupes->where('categorie', $cle)->values()])
                ->filter(fn (array $categorie) => $categorie['groupes']->isNotEmpty()),
        ]);
    }

    public function show(string $slug): View
    {
        $groupe = Groupe::where('slug', $slug)->firstOrFail();
        abort_unless($groupe->visible || (auth()->user()?->can('gerer-cours') ?? false), 404);

        /** @var Collection<int, Cours> $cours */
        $cours = $groupe->cours()->where('actif', true)->with('sessions')->get();

        // Salles (avec leur bâtiment) et moniteurs de tous les cours et sessions, chargés une seule fois.
        $elements = $cours->flatMap(fn (Cours $c) => [$c, ...$c->sessions->all()]);
        $salles = Salle::with('batiment')->whereIn('id', $elements->flatMap(fn ($e) => $e->idsSalles())->unique())->get();
        $membres = User::whereIn('id', $elements->flatMap(fn ($e) => $e->idsMoniteurs())->unique())->get();

        // Moniteurs du groupe (sans doublon), dans l'ordre des cours.
        $moniteurs = $elements->flatMap(fn ($e) => $e->idsMoniteurs())->unique()
            ->map(fn (int $id) => $membres->firstWhere('id', $id))->filter()->values();

        return view('groupes.show', [
            'groupe' => $groupe,
            'cours' => $cours,
            'salles' => $salles,
            'membres' => $membres,
            'moniteurs' => $moniteurs,
        ]);
    }

    public function tarifs(): View
    {
        return view('groupes.tarifs', [
            'categories' => collect(Groupe::CATEGORIES)
                ->map(fn (string $libelle, string $cle) => [
                    'libelle' => $libelle,
                    'groupes' => Groupe::where('visible', true)->where('categorie', $cle)->dansLOrdre()->get(),
                ])
                ->filter(fn (array $categorie) => $categorie['groupes']->isNotEmpty()),
            'bloc' => BlocContenu::where('cle', 'groupes.tarifs')->first(),
        ]);
    }

    /**
     * Horaire résumé d'un cours pour les cartes (« Mardi 18:00–20:00 · Jeudi 18:00–20:00 »).
     */
    public static function resumeHoraire(Cours $cours): ?string
    {
        if ($cours->sessions->isNotEmpty()) {
            return $cours->sessions->map(fn (SessionCours $s) => $s->libelleHoraire())->filter()->implode(' · ');
        }

        return $cours->libelleHoraire();
    }
}
