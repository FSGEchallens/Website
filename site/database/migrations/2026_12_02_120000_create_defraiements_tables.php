<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Défraiements (décomptes de salaire et de frais) :
 * - parametres : réglages simples clé => valeur (forfaits, prix du km, caissier·ère) ;
 * - decomptes : une fiche par personne et par période, ouverte puis envoyée, validée par 2 membres du comité, payée ;
 * - lignes_decompte : cours donnés, forfaits (cours / arbitrage), kilomètres, frais avec ou sans justificatif ;
 *   le taux est copié dans la ligne (un changement de tarif ne modifie pas les anciennes lignes) ;
 * - validations_decompte : qui a validé (2 personnes différentes du comité, jamais l'auteur).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parametres', function (Blueprint $table) {
            $table->id();
            $table->string('cle', 100)->unique();
            $table->string('valeur', 255)->nullable();
            $table->timestamps();
        });

        DB::table('parametres')->insert([
            ['cle' => 'defraiement.forfait_cours', 'valeur' => '20.00', 'created_at' => now(), 'updated_at' => now()],
            ['cle' => 'defraiement.forfait_arbitrage', 'valeur' => '30.00', 'created_at' => now(), 'updated_at' => now()],
            ['cle' => 'defraiement.prix_km', 'valeur' => '0.70', 'created_at' => now(), 'updated_at' => now()],
            ['cle' => 'defraiement.caissier_id', 'valeur' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Schema::create('decomptes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('titre', 150);
            $table->string('statut', 20)->default('ouvert')->index();
            // Compte pour le paiement, donné à l'envoi (IBAN chiffré dans la base).
            $table->text('iban')->nullable();
            $table->string('titulaire_compte', 150)->nullable();
            $table->dateTime('envoye_le')->nullable();
            $table->dateTime('valide_le')->nullable();
            $table->dateTime('paye_le')->nullable();
            $table->foreignId('paye_par')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note_controle')->nullable();
            $table->timestamps();
        });

        Schema::create('lignes_decompte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('decompte_id')->constrained('decomptes')->cascadeOnDelete();
            $table->string('type', 30);
            $table->date('date');
            $table->string('description', 255)->nullable();
            $table->decimal('quantite', 10, 2)->default(1);
            $table->decimal('taux', 10, 2)->default(0);
            $table->decimal('montant', 10, 2);
            $table->string('justificatif', 255)->nullable();
            $table->string('justificatif_nom', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('validations_decompte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('decompte_id')->constrained('decomptes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['decompte_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('validations_decompte');
        Schema::dropIfExists('lignes_decompte');
        Schema::dropIfExists('decomptes');
        Schema::dropIfExists('parametres');
    }
};
