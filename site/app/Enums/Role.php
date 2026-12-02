<?php

namespace App\Enums;

/**
 * Autorisation d'un membre (une seule par personne). Chaque niveau a aussi les droits des niveaux inférieurs :
 * Membre (= Aide-moniteur, mêmes droits) < Moniteur < Comité < Administrateur.
 * Les moniteurs d'un cours sont dans `cours.moniteurs` / `sessions_cours.moniteurs` (le premier est le principal).
 */
enum Role: string
{
    case Membre = 'membre';
    /** Mêmes droits qu'un membre ; sert surtout à la liste de distribution aide@. */
    case AideMoniteur = 'aide_moniteur';
    case Moniteur = 'moniteur';
    case Comite = 'comite';
    case Administrateur = 'administrateur';

    public function niveau(): int
    {
        return match ($this) {
            self::Membre, self::AideMoniteur => 1,
            self::Moniteur => 2,
            self::Comite => 3,
            self::Administrateur => 4,
        };
    }

    public function auMoins(self $role): bool
    {
        return $this->niveau() >= $role->niveau();
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Membre => 'Membre',
            self::AideMoniteur => 'Aide-moniteur',
            self::Moniteur => 'Moniteur',
            self::Comite => 'Comité',
            self::Administrateur => 'Administrateur',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Membre => 'Voit et modifie son propre profil.',
            self::AideMoniteur => 'Mêmes droits qu’un membre (liste aide@).',
            self::Moniteur => 'Gère les inscriptions de ses cours.',
            self::Comite => 'Gère les membres, les cours et les inscriptions.',
            self::Administrateur => 'Webmaster : tous les droits.',
        };
    }
}
