<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Comité et commissions :
 * - fonctions : les 5 fonctions officielles du comité (selon les statuts, `cle` fixe, non supprimables) et les
 *   commissions (créées par l'administrateur : Journalisme, Events…), chacune avec un e-mail de fonction facultatif ;
 * - fonction_membre : membres affectés (1 à n personnes par fonction), dans l'ordre choisi.
 *
 * Reprise : chaque personne cochée « Fait partie du comité » est placée dans la fonction officielle qui correspond
 * à sa fonction (Présidente → Président-e…), sinon dans une commission du même nom. Son e-mail de fonction devient
 * celui de la fonction. Les anciennes colonnes `users.comite_*` sont ensuite supprimées.
 */
return new class extends Migration
{
    private const OFFICIELLES = [
        'presidence' => 'Président-e',
        'vice_presidence' => 'Vice-président-e',
        'caisse' => 'Caissier-ère',
        'secretariat' => 'Secrétaire',
        'technique' => 'Responsable technique',
    ];

    public function up(): void
    {
        Schema::create('fonctions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->index();
            $table->string('cle', 30)->nullable()->unique();
            $table->string('nom', 100);
            $table->string('email', 255)->nullable();
            $table->unsignedInteger('ordre')->default(0);
            $table->timestamps();
        });

        Schema::create('fonction_membre', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fonction_id')->constrained('fonctions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('ordre')->default(0);
            $table->timestamps();
            $table->unique(['fonction_id', 'user_id']);
        });

        $ordre = 0;
        foreach (self::OFFICIELLES as $cle => $nom) {
            DB::table('fonctions')->insert(['type' => 'comite', 'cle' => $cle, 'nom' => $nom, 'ordre' => ++$ordre, 'created_at' => now(), 'updated_at' => now()]);
        }

        if (Schema::hasColumn('users', 'comite_membre')) {
            $this->reprendreLeComite();

            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['comite_membre', 'comite_ordre']);
            });
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn(['comite_membre', 'comite_fonction', 'comite_email', 'comite_ordre']);
            });
        }
    }

    private function reprendreLeComite(): void
    {
        $personnes = DB::table('users')->where('comite_membre', true)->orderBy('comite_ordre')->orderBy('nom')->get();

        foreach ($personnes as $personne) {
            $texte = Str::lower(Str::ascii((string) $personne->comite_fonction));
            $cle = match (true) {
                str_contains($texte, 'vice') => 'vice_presidence',
                str_contains($texte, 'presid') => 'presidence',
                str_contains($texte, 'caiss') || str_contains($texte, 'tresor') || str_contains($texte, 'financ') || str_contains($texte, 'compta') => 'caisse',
                str_contains($texte, 'secret') => 'secretariat',
                str_contains($texte, 'techn') => 'technique',
                default => null,
            };

            $fonction = $cle !== null
                ? DB::table('fonctions')->where('cle', $cle)->first()
                : DB::table('fonctions')->where('type', 'commission')->where('nom', $personne->comite_fonction ?: 'Membre du comité')->first();

            if ($fonction === null) {
                $id = DB::table('fonctions')->insertGetId([
                    'type' => 'commission', 'nom' => Str::limit((string) ($personne->comite_fonction ?: 'Membre du comité'), 100, ''),
                    'ordre' => (int) DB::table('fonctions')->where('type', 'commission')->max('ordre') + 1,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $fonction = DB::table('fonctions')->find($id);
            }

            if ($personne->comite_email && ! $fonction->email) {
                DB::table('fonctions')->where('id', $fonction->id)->update(['email' => $personne->comite_email]);
            }

            DB::table('fonction_membre')->insertOrIgnore([
                'fonction_id' => $fonction->id, 'user_id' => $personne->id,
                'ordre' => (int) DB::table('fonction_membre')->where('fonction_id', $fonction->id)->max('ordre') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('comite_membre')->default(false);
            $table->string('comite_fonction', 80)->nullable();
            $table->string('comite_email', 255)->nullable();
            $table->unsignedInteger('comite_ordre')->default(0);
        });

        Schema::dropIfExists('fonction_membre');
        Schema::dropIfExists('fonctions');
    }
};
