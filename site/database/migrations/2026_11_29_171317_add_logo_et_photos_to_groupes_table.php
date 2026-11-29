<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Logo facultatif d'un groupe (ex. Parents-enfants) et photos qui défilent sur sa page publique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groupes', function (Blueprint $table) {
            $table->string('logo', 255)->nullable()->after('infos_tarif');
            $table->json('photos')->nullable()->after('logo');
        });
    }

    public function down(): void
    {
        Schema::table('groupes', function (Blueprint $table) {
            $table->dropColumn(['logo', 'photos']);
        });
    }
};
