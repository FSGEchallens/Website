<?php

namespace App\Services;

use App\Models\Cours;
use App\Models\Salle;
use App\Models\SessionCours;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Plan horaire de la semaine : une colonne par jour, les créneaux dans l'ordre des heures.
 * Un créneau = un cours actif d'un groupe affiché (horaire du cours) ou une de ses sessions.
 * Pour une session, une salle, des moniteurs ou une remarque vides reprennent ceux du cours.
 */
class PlanHoraire
{
    public const JOURS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];

    /**
     * @return array{jours: array<int, string>, colonnes: array<int, array<int, array{horaire: string, salles: ?string, titre: string, moniteurs: array<int, string>, aides: array<int, string>, remarque: ?string}>>, lignes: int}
     */
    public function construire(): array
    {
        $cours = Cours::with(['groupe', 'sessions'])->where('actif', true)
            ->whereHas('groupe', fn ($q) => $q->where('visible', true))->get();
        $salles = Salle::with('batiment')->get();
        $membres = User::whereIn('id', $cours->flatMap(fn (Cours $c) => [
            ...$c->idsMoniteurs(), ...$c->idsAides(), ...$c->sessions->flatMap->idsMoniteurs(), ...$c->sessions->flatMap->idsAides(),
        ])->unique())->get();

        $creneaux = collect();

        foreach ($cours as $unCours) {
            if ($unCours->sessions->isEmpty()) {
                if ($unCours->jour && $unCours->heure_debut) {
                    $creneaux->push($this->creneau($unCours, null, $salles, $membres));
                }

                continue;
            }

            foreach ($unCours->sessions as $session) {
                if ($session->jour && $session->heure_debut) {
                    $creneaux->push($this->creneau($unCours, $session, $salles, $membres));
                }
            }
        }

        // Lundi à vendredi toujours ; samedi et dimanche seulement s'il y a des cours.
        $jours = array_filter(self::JOURS, fn ($nom, $jour) => $jour <= 5 || $creneaux->contains('jour', $jour), ARRAY_FILTER_USE_BOTH);
        $colonnes = [];

        foreach (array_keys($jours) as $jour) {
            $colonnes[$jour] = $creneaux->where('jour', $jour)->sortBy('tri')->map(fn ($c) => array_diff_key($c, ['jour' => 1, 'tri' => 1]))->values()->all();
        }

        return ['jours' => $jours, 'colonnes' => $colonnes, 'lignes' => max(1, ...array_map('count', $colonnes ?: [[]]))];
    }

    /**
     * @param  Collection<int, Salle>  $salles
     * @param  Collection<int, User>  $membres
     * @return array<string, mixed>
     */
    private function creneau(Cours $cours, ?SessionCours $session, Collection $salles, Collection $membres): array
    {
        $horaire = $session ?? $cours;
        $idsSalles = $session && $session->idsSalles() !== [] ? $session->idsSalles() : $cours->idsSalles();
        $source = $session && $session->idsMoniteurs() !== [] ? $session : $cours;
        $principaux = $source->idsMoniteursPrincipaux();
        // Responsables d'abord, puis les autres moniteurs, dans l'ordre enregistré.
        $ids = [...$principaux, ...array_diff($source->idsMoniteurs(), $principaux)];
        $aides = $session ? $session->idsAidesEffectifs() : $cours->idsAides();
        $remarque = trim(html_entity_decode(strip_tags((string) ($session?->remarque ?: $cours->remarque))));

        return [
            'jour' => (int) $horaire->jour,
            'tri' => substr((string) $horaire->heure_debut, 0, 5).'|'.substr((string) $horaire->heure_fin, 0, 5),
            'horaire' => $this->heure($horaire->heure_debut).' - '.$this->heure($horaire->heure_fin),
            'salles' => Salle::acronymesPour($idsSalles, $salles),
            'titre' => trim($cours->groupe?->nom.($cours->nom ? ' – '.$cours->nom : '')),
            'moniteurs' => collect($ids)->map(fn ($id) => $membres->firstWhere('id', $id)?->nomComplet())->filter()->values()->all(),
            'aides' => collect($aides)->map(fn ($id) => $membres->firstWhere('id', $id)?->nomComplet())->filter()->values()->all(),
            'remarque' => $remarque !== '' ? $remarque : null,
        ];
    }

    /** « 17:30:00 » => « 17h30 ». */
    private function heure(mixed $valeur): string
    {
        return $valeur ? str_replace(':', 'h', substr((string) $valeur, 0, 5)) : '?';
    }
}
