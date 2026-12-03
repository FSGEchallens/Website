<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Connexion par « login » (ex. prenom.nom) au lieu de l'e-mail société. La case « E-mail de société » donne
 * l'adresse login@gymechallens.ch. Reprise : login = partie avant le @ de l'e-mail société actuel.
 * Les liens d'invitation / mot de passe en cours sont gardés (leur clé devient le login).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('login', 64)->nullable()->unique()->after('id');
            $table->boolean('email_societe')->default(false)->after('email');
        });

        $domaine = '@'.mb_strtolower((string) config('app.domaine_email'));
        $pris = [];

        foreach (DB::table('users')->whereNotNull('email')->orderBy('id')->get(['id', 'email']) as $membre) {
            $email = mb_strtolower(trim($membre->email));
            $base = explode('@', $email)[0];
            $login = $base;

            for ($n = 2; in_array($login, $pris, true); $n++) {
                $login = $base.$n;
            }

            $pris[] = $login;
            DB::table('users')->where('id', $membre->id)->update([
                'login' => $login,
                'email_societe' => str_ends_with($email, $domaine),
            ]);

            foreach (['password_reset_tokens', 'invitation_tokens'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('email', $email)->update(['email' => $login]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['login']);
            $table->dropColumn(['login', 'email_societe']);
        });
    }
};
