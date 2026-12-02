<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tâches à faire à la main dans l'espace client VTX (boîtes e-mail et listes de distribution), créées
 * automatiquement quand une fiche membre, une affectation au comité / à une commission ou une commission change.
 * Le webmaster les valide une à une (« Fait ») sur la page Administration → E-mails.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taches_messagerie', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('fonction_id')->nullable()->constrained('fonctions')->nullOnDelete();
            $table->string('adresse', 255)->nullable();
            $table->string('cible', 255)->nullable();
            $table->string('details', 255)->nullable();
            $table->date('a_faire_des')->nullable();
            $table->string('statut', 20)->default('a_faire')->index();
            $table->dateTime('fait_le')->nullable();
            $table->foreignId('fait_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taches_messagerie');
    }
};
