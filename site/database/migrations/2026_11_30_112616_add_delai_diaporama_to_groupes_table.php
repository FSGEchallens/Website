<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Délai entre deux photos du diaporama de la page d'un groupe (1 à 10 secondes, 5 par défaut).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groupes', function (Blueprint $table) {
            $table->unsignedTinyInteger('delai_diaporama')->default(5)->after('photos');
        });
    }

    public function down(): void
    {
        Schema::table('groupes', function (Blueprint $table) {
            $table->dropColumn('delai_diaporama');
        });
    }
};
