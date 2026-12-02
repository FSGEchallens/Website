<?php

namespace App\Services;

use App\Models\AffectationFonction;
use App\Models\Fonction;
use App\Models\TacheMessagerie;
use App\Models\User;

/**
 * Crée les tâches à faire dans l'espace client VTX quand quelque chose change sur le site
 * (les boîtes e-mail et listes de distribution de la société se gèrent à la main chez VTX) :
 * - fiche membre : e-mail société attribué ou changé (boîte + déviation vers l'e-mail privé), e-mail privé changé
 *   (déviation), date de sortie (message d'absence tout de suite, suppression de la boîte un mois plus tard) ;
 * - affectation au comité / à une commission qui a un e-mail : ajout ou retrait de la liste de distribution ;
 * - commission : liste créée, changée ou supprimée.
 *
 * Les commandes lancées sur le serveur (imports de boîtes déjà existantes) ne créent pas de tâches ; `sans()` permet
 * aussi de les couper autour d'une action.
 */
class TachesMessagerie
{
    private static bool $actif = true;

    /**
     * Exécute une action sans créer de tâches (imports de données existantes).
     *
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    public static function sans(callable $action): mixed
    {
        $avant = self::$actif;
        self::$actif = false;

        try {
            return $action();
        } finally {
            self::$actif = $avant;
        }
    }

    public static function estSociete(?string $email): bool
    {
        return $email !== null && $email !== '' && str_ends_with(mb_strtolower($email), '@'.mb_strtolower((string) config('app.domaine_email')));
    }

    /**
     * Pas de tâche pour les commandes lancées sur le serveur (imports de boîtes déjà existantes, création de
     * l'administrateur) : seulement pour les changements faits sur les pages du site.
     */
    private static function actif(): bool
    {
        return self::$actif && ! (app()->runningInConsole() && ! app()->runningUnitTests());
    }

    public function membreEnregistre(User $membre, bool $nouveau): void
    {
        if (! self::actif()) {
            return;
        }

        $email = $membre->email;
        $ancienEmail = $nouveau ? null : $membre->getOriginal('email');

        // E-mail société attribué ou changé.
        if (($nouveau || $membre->wasChanged('email')) && self::estSociete($email)) {
            $this->creer($membre, self::estSociete($ancienEmail) ? 'renommer_boite' : 'creer_boite', $email, $membre->email_prive, details: self::estSociete($ancienEmail) ? $ancienEmail : null);
        } elseif (! $nouveau && $membre->wasChanged('email_prive') && self::estSociete($email)) {
            $this->creer($membre, 'modifier_deviation', $email, $membre->email_prive);
        }

        // Départ (date de sortie) : message d'absence maintenant, suppression de la boîte un mois plus tard.
        if (! $nouveau && $membre->wasChanged('date_sortie') && self::estSociete($email)) {
            if ($membre->date_sortie !== null && $membre->getOriginal('date_sortie') === null) {
                $this->creer($membre, 'message_absence', $email, $membre->email_prive);
                $this->creer($membre, 'supprimer_boite', $email, null, aFaireDes: $membre->date_sortie->copy()->addMonth()->toDateString());
            } elseif ($membre->date_sortie === null) {
                // Retour : les tâches de départ pas encore faites sont annulées.
                TacheMessagerie::enAttente()->where('user_id', $membre->id)->whereIn('type', ['message_absence', 'supprimer_boite'])
                    ->update(['statut' => 'annulee']);
            }
        }
    }

    public function affectationCreee(AffectationFonction $affectation): void
    {
        $this->liste($affectation, 'ajouter_liste');
    }

    public function affectationSupprimee(AffectationFonction $affectation): void
    {
        $this->liste($affectation, 'retirer_liste');
    }

    public function fonctionEnregistree(Fonction $fonction): void
    {
        if (! self::actif() || ! self::estSociete($fonction->email)) {
            return;
        }

        if ($fonction->wasRecentlyCreated || $fonction->wasChanged('email')) {
            $this->creer(null, 'creer_liste', $fonction->email, null, $fonction, $fonction->nom);
        }
    }

    public function fonctionSupprimee(Fonction $fonction): void
    {
        if (self::actif() && self::estSociete($fonction->email)) {
            $this->creer(null, 'supprimer_liste', $fonction->email, null, null, $fonction->nom);
        }
    }

    private function liste(AffectationFonction $affectation, string $type): void
    {
        $fonction = $affectation->fonction;
        $membre = $affectation->membre;

        if (! self::actif() || $fonction === null || $membre === null || ! self::estSociete($fonction->email)) {
            return;
        }

        $this->creer($membre, $type, $fonction->email, $membre->email ?: $membre->email_prive, $fonction, $fonction->nom);
    }

    private function creer(?User $membre, string $type, ?string $adresse, ?string $cible, ?Fonction $fonction = null, ?string $details = null, ?string $aFaireDes = null): void
    {
        TacheMessagerie::create([
            'type' => $type,
            'user_id' => $membre?->id,
            'fonction_id' => $fonction?->id,
            'adresse' => $adresse,
            'cible' => $cible ?: null,
            'details' => $details,
            'a_faire_des' => $aFaireDes,
            'statut' => 'a_faire',
        ]);
    }
}
