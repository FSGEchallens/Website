<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inscriptions aux cours (reprise de l'ancien site, sans durée : une inscription court jusqu'à la démission).
 * - payeurs : l'adulte inscrit ou le représentant légal d'un enfant ; c'est aussi l'adresse de facturation ;
 * - participants : la personne qui suit le cours (enfant, ou l'adulte lui-même) ; n° AVS chiffré ;
 * - inscriptions : participant + cours + statut.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payeurs', function (Blueprint $table) {
            $table->id();
            $table->string('prenom', 100);
            $table->string('nom', 100);
            $table->string('mobile', 30)->nullable();
            $table->string('telephone', 30)->nullable();
            $table->string('email', 255)->nullable()->index();
            $table->string('rue', 150)->nullable();
            $table->string('numero', 20)->nullable();
            $table->string('npa', 10)->nullable();
            $table->string('localite', 100)->nullable();
            $table->date('date_naissance')->nullable();
            $table->timestamps();
        });

        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payeur_id')->constrained('payeurs')->restrictOnDelete();
            $table->boolean('est_le_payeur')->default(false);
            $table->string('prenom', 100);
            $table->string('nom', 100);
            $table->date('date_naissance')->nullable();
            $table->text('avs')->nullable();
            $table->string('no_fsg', 20)->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('email', 255)->nullable();
            $table->boolean('droit_image')->nullable();
            $table->boolean('autorisation_soins')->nullable();
            $table->boolean('etudiant')->nullable();
            $table->timestamps();
        });

        Schema::create('inscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained('participants')->restrictOnDelete();
            $table->foreignId('cours_id')->nullable()->constrained('cours')->nullOnDelete();
            $table->string('cours_origine', 150)->nullable();
            $table->string('statut', 20)->index();
            $table->boolean('a_facturer')->default(false);
            $table->dateTime('date_inscription')->nullable();
            $table->text('remarque')->nullable();
            $table->boolean('conditions_acceptees')->default(false);
            $table->boolean('benevolat_accepte')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inscriptions');
        Schema::dropIfExists('participants');
        Schema::dropIfExists('payeurs');
    }
};
