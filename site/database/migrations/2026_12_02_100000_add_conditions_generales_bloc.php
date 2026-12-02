<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bloc « Inscription – conditions générales » : sans texte, il sert à inscrire au journal les remplacements
 * du PDF des conditions générales (storage/app/private/documents/conditions-generales.pdf).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('blocs_contenu')->where('cle', 'inscription.conditions')->exists()) {
            return;
        }

        DB::table('blocs_contenu')->insert([
            'cle' => 'inscription.conditions',
            'libelle' => 'Inscription – conditions générales (PDF)',
            'titre' => null,
            'contenu' => null,
            'avec_titre' => false,
            'masquable' => false,
            'visible' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('blocs_contenu')->where('cle', 'inscription.conditions')->delete();
    }
};
