<?php

namespace App\Console\Commands;

use App\Models\Participant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Complète les champs J+S des gymnastes déjà inscrits (seulement les champs vides) :
 * nationalité « CH » et langue maternelle « FR » partout, sexe d'après le prénom s'il ne fait pas de doute
 * (liste resources/data/prenoms.php). Les prénoms inconnus ou mixtes restent sans sexe : à compléter dans la fiche.
 */
#[Signature('participants:completer-js')]
#[Description('Complète nationalité, langue maternelle et sexe (d\'après le prénom) des gymnastes')]
class CompleterParticipantsJs extends Command
{
    public function handle(): int
    {
        $nationalite = Participant::whereNull('nationalite')->count();
        $langue = Participant::whereNull('langue_maternelle')->count();
        $sexe = 0;
        $inconnus = [];

        Participant::whereNull('nationalite')->orWhereNull('langue_maternelle')->orWhereNull('sexe')->orderBy('id')
            ->each(function (Participant $participant) use (&$sexe, &$inconnus): void {
                $participant->nationalite ??= 'CH';
                $participant->langue_maternelle ??= 'FR';

                if ($participant->sexe === null) {
                    $participant->sexe = self::sexeDuPrenom((string) $participant->prenom);
                    $participant->sexe === null ? $inconnus[] = $participant->prenom : $sexe++;
                }

                $participant->save();
            });

        $this->line("Nationalité CH : {$nationalite}, langue FR : {$langue}, sexe d'après le prénom : {$sexe}.");

        if ($inconnus !== []) {
            $this->line(count($inconnus).' gymnaste(s) sans sexe (à compléter dans la fiche) : '.implode(', ', array_unique($inconnus)).'.');
        }

        return self::SUCCESS;
    }

    /**
     * « f », « h », ou null si le prénom (son premier élément : « Jean » pour « Jean-Marc ») est inconnu ou mixte.
     */
    public static function sexeDuPrenom(string $prenom): ?string
    {
        static $liste = null;
        $liste ??= require resource_path('data/prenoms.php');
        $premier = Str::lower(Str::ascii((string) preg_split('/[\s\-]+/', trim($prenom))[0]));

        foreach (['f', 'h'] as $sexe) {
            if (in_array($premier, $liste[$sexe], true)) {
                return $sexe;
            }
        }

        return null;
    }
}
