<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal : nom de l'auteur quand personne n'est connecté (ex. le représentant légal qui modifie ses inscriptions
 * sur « Modifier mes inscriptions »), au lieu de « Système ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_modifications', function (Blueprint $table) {
            $table->string('auteur_nom', 120)->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('journal_modifications', function (Blueprint $table) {
            $table->dropColumn('auteur_nom');
        });
    }
};
