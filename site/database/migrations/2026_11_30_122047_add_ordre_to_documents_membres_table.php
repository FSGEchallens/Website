<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ordre d'affichage des informations à télécharger, choisi par le comité (↑ ↓).
 * Les informations existantes gardent leur ordre actuel (la plus récente en haut).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents_membres', function (Blueprint $table) {
            $table->integer('ordre')->default(0)->after('nom_fichier');
        });

        foreach (DB::table('documents_membres')->orderByDesc('id')->pluck('id') as $rang => $id) {
            DB::table('documents_membres')->where('id', $id)->update(['ordre' => $rang + 1]);
        }
    }

    public function down(): void
    {
        Schema::table('documents_membres', function (Blueprint $table) {
            $table->dropColumn('ordre');
        });
    }
};
