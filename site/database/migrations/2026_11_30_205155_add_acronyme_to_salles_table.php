<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Acronyme des salles (ex. CC3 = Court-Champ salle 3), unique. Les salles connues reçoivent le leur :
 * PLG = Poliez-le-Grand, CC1 à CC4 = Court-Champ salles 1 à 4, CHA = château.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salles', function (Blueprint $table) {
            $table->string('acronyme', 10)->nullable()->unique()->after('nom');
        });

        $salles = DB::table('salles')->join('batiments', 'batiments.id', '=', 'salles.batiment_id')
            ->select('salles.id', 'salles.nom', 'batiments.nom as batiment')->get();
        $dejaPris = [];

        foreach ($salles as $salle) {
            $batiment = Str::lower(Str::ascii($salle->batiment));
            $nom = Str::lower(Str::ascii($salle->nom));

            $acronyme = match (true) {
                str_contains($batiment, 'poliez') => 'PLG',
                str_contains($batiment, 'court-champ') && preg_match('/\b([1-4])\b/', $nom, $m) === 1 => 'CC'.$m[1],
                str_contains($batiment, 'chateau') => 'CHA',
                default => null,
            };

            if ($acronyme !== null && ! in_array($acronyme, $dejaPris, true)) {
                DB::table('salles')->where('id', $salle->id)->update(['acronyme' => $acronyme]);
                $dejaPris[] = $acronyme;
            }
        }
    }

    public function down(): void
    {
        Schema::table('salles', function (Blueprint $table) {
            $table->dropUnique(['acronyme']);
            $table->dropColumn('acronyme');
        });
    }
};
