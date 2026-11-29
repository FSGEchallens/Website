<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Page « Tarifs » : les prix des groupes viennent de la gestion des cours ; ce bloc, modifiable par le comité,
 * contient les tarifs particuliers et les conditions (repris de l'ancien site).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('blocs_contenu')->where('cle', 'groupes.tarifs')->exists()) {
            return;
        }

        DB::table('blocs_contenu')->insert([
            'cle' => 'groupes.tarifs',
            'libelle' => 'Les groupes – tarifs particuliers et conditions',
            'titre' => null,
            'contenu' => '<p><strong>Tarifs particuliers</strong></p>'
                .'<ul>'
                .'<li><strong>Apprentis, étudiants : CHF 170.–</strong> par année scolaire, sur présentation de la carte d’apprenti ou d’étudiant (prix forfaitaire).</li>'
                .'<li><strong>2<sup>e</sup> cours dans la société : CHF 100.–</strong> par année scolaire (s’applique sur le moins cher des deux).</li>'
                .'<li><strong>Membre passif : CHF 50.–</strong> par année scolaire. Devenez ou restez membre même si vous ne participez pas à un cours : vous obtenez ainsi un droit de vote à l’assemblée générale.</li>'
                .'</ul>'
                .'<p><strong>Conditions</strong></p>'
                .'<p>Tous les tarifs s’entendent en francs suisses, sous réserve de modifications de prix et de prestations. '
                .'En cas de paiement au guichet, un supplément de 2 francs sera facturé. '
                .'Une fois inscrit, la cotisation est due même si votre enfant arrête en cours d’année (année scolaire). '
                .'Les cotisations ne sont pas calculées au prorata si un gymnaste commence en cours d’année. '
                .'En cas de rappel, un supplément de CHF 15.– sera perçu pour les frais administratifs.</p>',
            'avec_titre' => false,
            'masquable' => false,
            'visible' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('blocs_contenu')->where('cle', 'groupes.tarifs')->delete();
    }
};
