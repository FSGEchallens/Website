<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Photo (ou PDF) de la carte d'apprenti·e / étudiant·e, obligatoire quand la case est cochée dans le formulaire
 * d'inscription (tarif réduit). Fichier dans storage/app/private/cartes-etudiant, jamais public.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->string('carte_etudiant')->nullable()->after('etudiant');
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropColumn('carte_etudiant');
        });
    }
};
