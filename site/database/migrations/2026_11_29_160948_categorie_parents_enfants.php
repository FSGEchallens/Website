<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nouvelle catégorie de groupe « Parents-enfants » (en plus de Jeunesse et Adulte),
 * pour les groupes Parent-enfant et Baby gym.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('groupes')->whereIn('slug', ['baby-gym', 'parent-enfant'])->update(['categorie' => 'parents-enfants']);
    }

    public function down(): void
    {
        DB::table('groupes')->where('categorie', 'parents-enfants')->update(['categorie' => 'jeunesse']);
    }
};
