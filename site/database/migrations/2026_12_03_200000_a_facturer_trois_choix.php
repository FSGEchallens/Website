<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * « À facturer » : Non / Oui - normal / Oui - spécial (au lieu de oui / non), et « Info facturation » (texte libre du
 * moniteur pour un cas spécial, ex. « 1 adulte avec ses 2 jumeaux, -40 % »). Reprise : oui => Oui - normal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inscriptions', function (Blueprint $table) {
            $table->string('facturation', 20)->default('non')->after('a_facturer');
            $table->string('info_facturation', 255)->nullable()->after('facturation');
        });

        DB::table('inscriptions')->where('a_facturer', true)->update(['facturation' => 'oui_normal']);

        Schema::table('inscriptions', function (Blueprint $table) {
            $table->dropColumn('a_facturer');
        });
        Schema::table('inscriptions', function (Blueprint $table) {
            $table->renameColumn('facturation', 'a_facturer');
        });
    }

    public function down(): void
    {
        Schema::table('inscriptions', function (Blueprint $table) {
            $table->boolean('facture_bool')->default(false)->after('a_facturer');
        });

        DB::table('inscriptions')->where('a_facturer', '!=', 'non')->update(['facture_bool' => true]);

        Schema::table('inscriptions', function (Blueprint $table) {
            $table->dropColumn(['a_facturer', 'info_facturation']);
        });
        Schema::table('inscriptions', function (Blueprint $table) {
            $table->renameColumn('facture_bool', 'a_facturer');
        });
    }
};
