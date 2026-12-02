<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tâches e-mail (VTX) : si une fiche créée par erreur (doublon) est supprimée par l'administrateur, ses tâches
 * gardent l'adresse et la description, mais plus le lien vers la fiche (les tâches en attente sont annulées avant).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taches_messagerie', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('taches_messagerie', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }
};
