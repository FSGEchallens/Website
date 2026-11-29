<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salaire horaire d'un membre (moniteurs), en CHF. Modifié par le comité et l'administrateur uniquement,
 * avec un motif obligatoire inscrit au journal des modifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('salaire_horaire', 6, 2)->nullable()->after('date_sortie');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('salaire_horaire');
        });
    }
};
