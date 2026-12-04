<?php

use App\Models\Inscription;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historique des changements de statut et de « À facturer » de chaque inscription (auteur, date, avant → après),
 * affiché dans la fiche de l'inscription. Reprise : les changements déjà inscrits au journal des modifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historique_inscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscription_id')->constrained()->cascadeOnDelete();
            // Nom de l'auteur gardé à part : l'historique reste lisible même si la fiche membre est supprimée.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('auteur', 120)->nullable();
            $table->string('champ', 20);
            $table->string('avant', 20)->nullable();
            $table->string('apres', 20)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['inscription_id', 'created_at']);
        });

        $this->reprendreLeJournal();
    }

    public function down(): void
    {
        Schema::dropIfExists('historique_inscriptions');
    }

    private function reprendreLeJournal(): void
    {
        $existantes = DB::table('inscriptions')->pluck('id')->flip();
        $noms = DB::table('users')->get(['id', 'prenom', 'nom'])->keyBy('id');
        // Avant le 03.12.2026, « À facturer » était oui / non.
        $facturation = fn (mixed $v): ?string => match (true) {
            $v === null => null,
            in_array($v, [true, 1, '1'], true) => 'oui_normal',
            in_array($v, [false, 0, '0'], true) => 'non',
            default => (string) $v,
        };

        DB::table('journal_modifications')
            ->where('sujet_type', Inscription::class)->where('action', 'modification')
            ->orderBy('id')
            ->each(function (object $ligne) use ($existantes, $noms, $facturation): void {
                if (! $existantes->has($ligne->sujet_id)) {
                    return;
                }

                $avant = json_decode((string) $ligne->anciennes_valeurs, true) ?: [];
                $apres = json_decode((string) $ligne->nouvelles_valeurs, true) ?: [];
                $auteur = $noms->get($ligne->user_id);

                foreach (['statut', 'a_facturer'] as $champ) {
                    if (! array_key_exists($champ, $apres)) {
                        continue;
                    }

                    $de = $champ === 'a_facturer' ? $facturation($avant[$champ] ?? null) : ($avant[$champ] ?? null);
                    $a = $champ === 'a_facturer' ? $facturation($apres[$champ]) : $apres[$champ];

                    if ($de === $a) {
                        continue;
                    }

                    DB::table('historique_inscriptions')->insert([
                        'inscription_id' => $ligne->sujet_id,
                        'user_id' => $auteur?->id,
                        'auteur' => $auteur ? trim($auteur->prenom.' '.$auteur->nom) : null,
                        'champ' => $champ,
                        'avant' => $de,
                        'apres' => $a,
                        'created_at' => $ligne->created_at,
                    ]);
                }
            });
    }
};
