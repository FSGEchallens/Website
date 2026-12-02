<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historique du salaire horaire : montant, date de début de validité et motif. Le salaire d'un jour donné est
 * celui de la ligne la plus récente qui commence ce jour-là ou avant (les défraiements utilisent la date du cours).
 *
 * Reprise : le salaire actuel de chaque membre (`users.salaire_horaire`) devient une ligne valable depuis sa date
 * d'entrée (sinon depuis le 01.01.2000), puis la colonne est supprimée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salaires_horaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('valable_des');
            $table->decimal('montant', 8, 2);
            $table->string('motif', 500);
            $table->timestamps();
            $table->unique(['user_id', 'valable_des']);
        });

        if (Schema::hasColumn('users', 'salaire_horaire')) {
            foreach (DB::table('users')->whereNotNull('salaire_horaire')->get(['id', 'salaire_horaire', 'date_entree']) as $membre) {
                DB::table('salaires_horaires')->insert([
                    'user_id' => $membre->id,
                    'valable_des' => $membre->date_entree ?: '2000-01-01',
                    'montant' => $membre->salaire_horaire,
                    'motif' => 'Salaire repris de la fiche membre',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('salaire_horaire');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('salaire_horaire', 8, 2)->nullable();
        });

        Schema::dropIfExists('salaires_horaires');
    }
};
