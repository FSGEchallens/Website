<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Champs demandés par l'importation de personnes de Jeunesse+Sport (fichier CSV de la BDNS) :
 * sexe (h / f), nationalité (CH, LI, autre) et langue maternelle (FR, DE, IT, autre) du gymnaste,
 * pays (code ISO à 2 lettres, Suisse par défaut) de l'adresse du représentant légal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->string('sexe', 1)->nullable()->after('date_naissance');
            $table->string('nationalite', 6)->nullable()->after('sexe');
            $table->string('langue_maternelle', 6)->nullable()->after('nationalite');
        });

        Schema::table('payeurs', function (Blueprint $table) {
            $table->string('pays', 2)->default('CH')->after('localite');
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropColumn(['sexe', 'nationalite', 'langue_maternelle']);
        });

        Schema::table('payeurs', function (Blueprint $table) {
            $table->dropColumn('pays');
        });
    }
};
