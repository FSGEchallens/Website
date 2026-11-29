<?php

namespace App\Support;

use App\Models\Groupe;
use Illuminate\Support\Facades\Cache;

/**
 * Menu « Les groupes » du site, construit à partir des groupes visibles, par catégorie
 * (Parents-enfants, Jeunesse, Adulte). Gardé en cache, vidé à chaque modification d'un groupe.
 */
class MenuGroupes
{
    public const CLE_CACHE = 'menu.groupes';

    /**
     * @return array<int, array{categorie: string, libelle: string, groupes: array<int, array{nom: string, slug: string}>}>
     */
    public static function categories(): array
    {
        return Cache::rememberForever(self::CLE_CACHE, function (): array {
            $groupes = Groupe::where('visible', true)->dansLOrdre()->get(['nom', 'slug', 'categorie']);
            $categories = [];

            foreach (Groupe::CATEGORIES as $categorie => $libelle) {
                $liste = $groupes->where('categorie', $categorie)
                    ->map(fn (Groupe $g) => ['nom' => $g->nom, 'slug' => $g->slug])
                    ->values()->all();

                if ($liste !== []) {
                    $categories[] = ['categorie' => $categorie, 'libelle' => $libelle, 'groupes' => $liste];
                }
            }

            return $categories;
        });
    }

    public static function vider(): void
    {
        Cache::forget(self::CLE_CACHE);
    }
}
