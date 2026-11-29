<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ventes en ligne (ex. vidéo du spectacle) : paiement d'avance par Stripe Checkout (TWINT, cartes…).
 * - ventes : ce que le club vend (titre, texte, prix, ouverte, lien à envoyer aux acheteurs) ;
 * - commandes : une par acheteur ; « payée » seulement quand Stripe a confirmé le paiement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ventes', function (Blueprint $table) {
            $table->id();
            $table->string('titre', 150);
            $table->string('slug', 160)->unique();
            $table->longText('description')->nullable();
            $table->decimal('prix', 8, 2);
            $table->unsignedSmallInteger('quantite_max')->default(5);
            $table->boolean('ouverte')->default(false);
            $table->date('date_fin')->nullable();
            $table->text('lien_produit')->nullable();
            $table->text('message_lien')->nullable();
            $table->timestamps();
        });

        Schema::create('commandes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vente_id')->constrained('ventes')->restrictOnDelete();
            $table->string('reference', 20)->unique();
            $table->string('prenom', 80);
            $table->string('nom', 80);
            $table->string('email', 255);
            $table->unsignedSmallInteger('quantite');
            $table->decimal('montant', 10, 2);
            $table->string('statut', 20)->default('en_attente')->index();
            $table->string('stripe_session_id', 255)->nullable()->unique();
            $table->string('stripe_paiement_id', 255)->nullable();
            $table->timestamp('payee_le')->nullable();
            $table->timestamp('lien_envoye_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commandes');
        Schema::dropIfExists('ventes');
    }
};
