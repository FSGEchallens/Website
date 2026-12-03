<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aide-moniteurs d'un cours ou d'une session : liste d'identifiants de membres (en plus des moniteurs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cours', function (Blueprint $table) {
            $table->json('aides')->nullable()->after('moniteurs_principaux');
        });
        Schema::table('sessions_cours', function (Blueprint $table) {
            $table->json('aides')->nullable()->after('moniteurs_principaux');
        });
    }

    public function down(): void
    {
        Schema::table('cours', fn (Blueprint $table) => $table->dropColumn('aides'));
        Schema::table('sessions_cours', fn (Blueprint $table) => $table->dropColumn('aides'));
    }
};
