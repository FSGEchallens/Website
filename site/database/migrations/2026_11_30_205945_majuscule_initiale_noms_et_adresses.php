<?php

use App\Support\Texte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Données déjà enregistrées : première lettre en majuscule pour le prénom, le nom, la rue et la localité
 * (représentants légaux, gymnastes et membres). Les nouvelles saisies le sont automatiquement (trait MajusculeInitiale).
 */
return new class extends Migration
{
    private const CHAMPS = [
        'payeurs' => ['prenom', 'nom', 'rue', 'localite'],
        'participants' => ['prenom', 'nom'],
        'users' => ['prenom', 'nom', 'rue', 'localite'],
    ];

    public function up(): void
    {
        foreach (self::CHAMPS as $table => $champs) {
            DB::table($table)->select(['id', ...$champs])->orderBy('id')->chunkById(500, function ($lignes) use ($table, $champs): void {
                foreach ($lignes as $ligne) {
                    $modifications = [];

                    foreach ($champs as $champ) {
                        $valeur = $ligne->{$champ};

                        if (is_string($valeur) && $valeur !== '') {
                            $corrigee = Texte::majusculeInitiale($valeur);

                            if ($corrigee !== $valeur) {
                                $modifications[$champ] = $corrigee;
                            }
                        }
                    }

                    if ($modifications !== []) {
                        DB::table($table)->where('id', $ligne->id)->update($modifications);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // Rien à défaire : l'ancienne casse n'est pas conservée.
    }
};
