<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Règle du site : on ne supprime jamais une donnée liée à d'autres (pas de données orphelines). Un membre qui part
 * reçoit une date de sortie (ancien membre) ; un groupe se masque ; un cours devient inactif.
 *
 * La base refuse désormais de supprimer un membre qui a des fonctions, des salaires ou qui a payé un décompte,
 * un groupe cité dans des notes de frais, ou un cours qui a des inscriptions (au lieu d'effacer ou de vider ces liens).
 */
return new class extends Migration
{
    /** table => [colonne, table liée] */
    private const LIENS = [
        'fonction_membre' => ['user_id', 'users'],
        'salaires_horaires' => ['user_id', 'users'],
        'decomptes' => ['paye_par', 'users'],
        'lignes_decompte' => ['groupe_id', 'groupes'],
        'inscriptions' => ['cours_id', 'cours'],
    ];

    public function up(): void
    {
        foreach (self::LIENS as $table => [$colonne, $liee]) {
            Schema::table($table, function (Blueprint $t) use ($colonne, $liee): void {
                $t->dropForeign([$colonne]);
                $t->foreign($colonne)->references('id')->on($liee)->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::LIENS as $table => [$colonne, $liee]) {
            Schema::table($table, function (Blueprint $t) use ($colonne, $liee, $table): void {
                $t->dropForeign([$colonne]);
                $cle = $t->foreign($colonne)->references('id')->on($liee);
                in_array($table, ['fonction_membre', 'salaires_horaires'], true) ? $cle->cascadeOnDelete() : $cle->nullOnDelete();
            });
        }
    }
};
