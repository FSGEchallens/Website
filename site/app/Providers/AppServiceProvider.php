<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\AffectationFonction;
use App\Models\Decompte;
use App\Models\Fonction;
use App\Models\Groupe;
use App\Models\User;
use App\Services\TachesMessagerie;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Tâches à faire dans l'espace client VTX (boîtes e-mail et listes de distribution).
        User::created(fn (User $membre) => app(TachesMessagerie::class)->membreEnregistre($membre, nouveau: true));
        User::updated(fn (User $membre) => app(TachesMessagerie::class)->membreEnregistre($membre, nouveau: false));
        AffectationFonction::created(fn (AffectationFonction $affectation) => app(TachesMessagerie::class)->affectationCreee($affectation));
        AffectationFonction::deleted(fn (AffectationFonction $affectation) => app(TachesMessagerie::class)->affectationSupprimee($affectation));
        Fonction::saved(fn (Fonction $fonction) => app(TachesMessagerie::class)->fonctionEnregistree($fonction));
        Fonction::deleted(fn (Fonction $fonction) => app(TachesMessagerie::class)->fonctionSupprimee($fonction));

        // Dates en français (« 14 septembre 2019 »).
        Carbon::setLocale(config('app.locale'));

        // Mot de passe fort : 12 à 64 caractères, majuscule, minuscule, chiffre et caractère spécial
        // (tous les signes et l'espace sont acceptés). Hors tests, refus des mots de passe ayant fuité
        // (Have I Been Pwned, anonyme : seuls 5 caractères de l'empreinte SHA-1 sont envoyés).
        Password::defaults(function () {
            $regle = Password::min(12)->max(64)->mixedCase()->numbers()->symbols();

            return $this->app->runningUnitTests() ? $regle : $regle->uncompromised();
        });

        // Voir et créer des membres : comité et administrateur.
        Gate::define('gerer-membres', fn (User $user) => $user->peutGererLesMembres());

        // Le comité ne peut pas modifier la fiche d'un administrateur (sinon il pourrait changer son e-mail de connexion).
        Gate::define('modifier-membre', fn (User $user, User $membre) => $user->estAdministrateur()
            || ($user->peutGererLesMembres() && ! $membre->estAdministrateur()));

        Gate::define('attribuer-role-administrateur', fn (User $user) => $user->estAdministrateur());

        // Contenus du site public (partenaires, puis pages…) : comité et administrateur.
        Gate::define('gerer-contenu', fn (User $user) => $user->aAuMoins(Role::Comite));

        // Résultats des concours : publiés par les moniteurs (et le comité, l'administrateur).
        Gate::define('publier-resultats', fn (User $user) => $user->aAuMoins(Role::Moniteur));

        // Galerie photo (albums et photos) : moniteurs, comité et administrateur.
        Gate::define('gerer-galerie', fn (User $user) => $user->aAuMoins(Role::Moniteur));

        // Groupes, cours et sessions : comité et administrateur.
        Gate::define('supprimer-inscription', fn (User $user) => $user->estAdministrateur());
        // Défraiements : chacun gère ses décomptes ; le comité configure et contrôle ; paie : les personnes de la
        // fonction « Caissier-ère » du comité (page « Comité et commissions »), ou l'administrateur.
        Gate::define('gerer-defraiements', fn (User $user) => $user->aAuMoins(Role::Comite));
        Gate::define('payer-defraiements', fn (User $user) => $user->estAdministrateur()
            || $user->fonctions()->where('cle', 'caisse')->exists());
        Gate::define('controler-defraiements', fn (User $user) => Gate::forUser($user)->any(['gerer-defraiements', 'payer-defraiements']));
        Gate::define('voir-decompte', fn (User $user, Decompte $decompte) => $decompte->user_id === $user->id
            || Gate::forUser($user)->allows('controler-defraiements'));
        Gate::define('consulter-inscriptions', fn (User $user) => $user->aAuMoins(Role::Moniteur));
        Gate::define('gerer-cours', fn (User $user) => $user->aAuMoins(Role::Comite));

        // Page publique d'un groupe (sous-titre, présentation, prérequis, concours, photos) :
        // le comité et l'administrateur, ainsi que les moniteurs de ce groupe.
        Gate::define('modifier-page-groupe', fn (User $user, Groupe $groupe) => $user->aAuMoins(Role::Comite)
            || ($user->aAuMoins(Role::Moniteur) && in_array($user->id, $groupe->idsMoniteurs(), true)));

        // Journal des modifications (qui a modifié quoi, restauration) : administrateur uniquement pour le moment.
        Gate::define('consulter-journal', fn (User $user) => $user->estAdministrateur());
    }
}
