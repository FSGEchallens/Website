<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documents de l'espace membre : deux rubriques (« Informations à télécharger » et « Aide » = guides de formation)
 * et un niveau minimal pour les voir (membre, moniteur, comité, administrateur).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents_membres', function (Blueprint $table) {
            $table->string('rubrique', 20)->default('informations')->after('id')->index();
            $table->string('role_minimal', 20)->default('membre')->after('rubrique');
        });
    }

    public function down(): void
    {
        Schema::table('documents_membres', function (Blueprint $table) {
            $table->dropIndex(['rubrique']);
            $table->dropColumn(['rubrique', 'role_minimal']);
        });
    }
};
