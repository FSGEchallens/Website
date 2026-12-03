<?php

namespace App\Console\Commands;

use App\Models\Cours;
use App\Models\Inscription;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Bilan des inscriptions (sans aucun nom de personne) : nombre par statut, et pour chaque cours de l'ancien site
 * le cours auquel il a été relié. Permet de vérifier l'import depuis une tâche planifiée de Plesk.
 */
#[Signature('inscriptions:bilan {--non-relies : Afficher seulement les cours de l\'ancien site reliés à aucun cours}')]
#[Description('Affiche le bilan des inscriptions (par statut et par cours), sans données personnelles')]
class BilanInscriptions extends Command
{
    public function handle(): int
    {
        if ($this->option('non-relies')) {
            $lignes = Inscription::whereNull('cours_id')->selectRaw('cours_origine, count(*) as nombre')
                ->groupBy('cours_origine')->orderBy('cours_origine')->get();
            $this->info($lignes->sum('nombre').' inscription(s) sans cours relié :');

            foreach ($lignes as $ligne) {
                $this->line(' - '.($ligne->cours_origine ?: '(sans libellé)').' ('.$ligne->nombre.')');
            }

            return self::SUCCESS;
        }

        $this->info(Inscription::count().' inscription(s) dans la base.');

        foreach (Inscription::selectRaw('statut, a_facturer, count(*) as nombre')->groupBy('statut', 'a_facturer')->get() as $ligne) {
            $this->line(' - '.$ligne->libelleStatut().($ligne->estAFacturer() ? ' (à facturer : '.$ligne->libelleFacturation().')' : '').' : '.$ligne->nombre);
        }

        $this->newLine();
        $this->info('Cours de l\'ancien site => cours relié :');
        $cours = Cours::with('groupe')->get()->keyBy('id');
        $correspondances = Inscription::selectRaw('cours_origine, cours_id, count(*) as nombre')
            ->groupBy('cours_origine', 'cours_id')->orderBy('cours_origine')->get();

        foreach ($correspondances as $ligne) {
            $cible = $cours->get($ligne->cours_id);
            $this->line(' - '.($ligne->cours_origine ?: '(sans libellé)').' => '
                .($cible ? $cible->groupe?->nom.' / '.$cible->libelle() : 'NON RELIÉ').' ('.$ligne->nombre.')');
        }

        return self::SUCCESS;
    }
}
