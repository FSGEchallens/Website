<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\AffectationFonction;
use App\Models\Fonction;
use App\Models\User;
use App\Services\MembresAncienSite;
use App\Support\NumeroMobile;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Importe les membres du comité depuis la page « Le comité » de l'ancien site WordPress.
 *
 * Pour chaque fiche : le membre est retrouvé (même prénom et nom) ou créé, puis coché « Fait partie du comité »
 * dans sa fonction (une des 5 fonctions officielles du comité, sinon une commission du même nom), avec
 * l'e-mail de fonction (ex. presidence@gymechallens.ch) s'il n'y en a pas encore.
 * Son autorisation passe à Comité si elle était plus basse (un administrateur reste administrateur).
 * Aucune invitation n'est envoyée.
 *
 * Les données sont lues sur l'ancien site au moment de l'import, jamais mises dans le code (dépôt public).
 * À lancer sur le serveur. Sur Plesk : tâche planifiée, script site/artisan, arguments « comite:importer ».
 * Sans doublon : une personne déjà cochée « Fait partie du comité » est laissée telle quelle.
 */
#[Signature('comite:importer {--url=https://gymechallens.ch/le-comite/ : Page du comité de l\'ancien site}')]
#[Description('Importe les membres du comité depuis l\'ancien site WordPress')]
class ImporterComite extends Command
{
    public function handle(MembresAncienSite $membres): int
    {
        $url = (string) $this->option('url');

        try {
            $reponse = Http::timeout(30)->get($url);
        } catch (Throwable $exception) {
            $this->error('Impossible de lire '.$url.' : '.$exception->getMessage());

            return self::FAILURE;
        }

        if (! $reponse->successful()) {
            $this->error('Impossible de lire '.$url.' (code '.$reponse->status().').');

            return self::FAILURE;
        }

        $fiches = $membres->fiches($reponse->body());

        if ($fiches === []) {
            $this->warn('Aucun membre du comité trouvé sur la page.');

            return self::SUCCESS;
        }

        foreach ($fiches as $nom => $fiche) {
            DB::transaction(function () use ($membres, $nom, $fiche): void {
                $membre = $membres->trouver($nom);
                $cree = $membre === null;

                // L'e-mail de la fiche est celui de la fonction : il ne devient pas l'identifiant de connexion.
                $membre ??= $membres->creer($nom, $fiche, Role::Comite, garderEmail: false);

                // Fonction officielle (Présidente → Président-e…), sinon une commission du même nom.
                $intitule = $fiche['poste'] ?: 'Membre du comité';
                $cle = Fonction::cleOfficielle($intitule);
                $fonction = $cle !== null
                    ? Fonction::where('cle', $cle)->firstOrFail()
                    : Fonction::firstOrCreate(['type' => 'commission', 'nom' => mb_substr($intitule, 0, 100)], ['ordre' => (int) Fonction::where('type', 'commission')->max('ordre') + 1]);

                if (AffectationFonction::where('fonction_id', $fonction->id)->where('user_id', $membre->id)->exists()) {
                    $this->line('Déjà au comité : '.$nom.' ('.$fonction->nom.')');

                    return;
                }

                $email = $this->emailDeFonction($fiche['email'] ?? null, $membre);
                if ($email !== null && $fonction->email === null) {
                    $fonction->update(['email' => $email]);
                }

                AffectationFonction::create([
                    'fonction_id' => $fonction->id, 'user_id' => $membre->id,
                    'ordre' => (int) AffectationFonction::where('fonction_id', $fonction->id)->max('ordre') + 1,
                ]);
                $membre->mobile ??= NumeroMobile::normaliser($fiche['mobile'] ?? null);

                if (! $membre->roleReel()->auMoins(Role::Comite)) {
                    $membre->forceFill(['role' => Role::Comite]);
                }

                $membre->save();
                $this->info(($cree ? 'Créé et ajouté au comité : ' : 'Ajouté au comité : ').$nom.' ('.$fonction->nom.')');
            });
        }

        $this->newLine();
        $this->info('Pensez à compléter les fiches créées (titre, e-mail société, e-mail privé), puis à envoyer les invitations.');

        return self::SUCCESS;
    }

    /**
     * E-mail de fonction du club (ex. presidence@…) ; ignoré s'il est déjà l'e-mail de connexion de la personne.
     */
    private function emailDeFonction(?string $email, User $membre): ?string
    {
        if ($email === null || ! str_ends_with($email, '@'.config('app.domaine_email')) || $email === $membre->email) {
            return null;
        }

        return $email;
    }
}
