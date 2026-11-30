<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Un cours (ou une session) peut avoir plusieurs moniteurs principaux : `moniteurs_principaux` = liste des
 * identifiants cochés « Principal » (parmi `moniteurs`). Jusqu'ici, le premier de la liste était le principal :
 * il le reste.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['cours', 'sessions_cours'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->json('moniteurs_principaux')->nullable()->after('moniteurs');
            });

            foreach (DB::table($table)->whereNotNull('moniteurs')->get(['id', 'moniteurs']) as $ligne) {
                $moniteurs = json_decode((string) $ligne->moniteurs, true) ?: [];

                if ($moniteurs !== []) {
                    DB::table($table)->where('id', $ligne->id)->update(['moniteurs_principaux' => json_encode([(int) $moniteurs[0]])]);
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['cours', 'sessions_cours'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('moniteurs_principaux');
            });
        }
    }
};
