<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le champ « Autre téléphone » du représentant légal est abandonné (seul le mobile est gardé).
 * Les numéros enregistrés dans cette colonne sont effacés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payeurs', function (Blueprint $table) {
            $table->dropColumn('telephone');
        });
    }

    public function down(): void
    {
        Schema::table('payeurs', function (Blueprint $table) {
            $table->string('telephone', 30)->nullable()->after('mobile');
        });
    }
};
