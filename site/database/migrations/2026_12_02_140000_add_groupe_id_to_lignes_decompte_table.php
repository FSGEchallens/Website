<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Défraiements : groupe du cours donné (à titre informatif). La durée d'un cours est désormais saisie en minutes
 * (`quantite` = minutes pour le type « cours », montant = minutes / 60 × salaire horaire).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lignes_decompte', function (Blueprint $table) {
            $table->foreignId('groupe_id')->nullable()->after('type')->constrained('groupes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lignes_decompte', function (Blueprint $table) {
            $table->dropConstrainedForeignId('groupe_id');
        });
    }
};
