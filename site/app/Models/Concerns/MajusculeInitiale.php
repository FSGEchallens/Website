<?php

namespace App\Models\Concerns;

use App\Support\Texte;

/**
 * Met une majuscule à la première lettre de certains champs (prénom, nom, rue, localité) à chaque enregistrement,
 * quelle que soit la saisie (formulaire, import…). Le reste du texte n'est pas modifié (« de Rham » → « De Rham »,
 * « jean-pierre » → « Jean-pierre », « McDonald » reste « McDonald »).
 *
 * Le modèle liste ses champs dans la constante CHAMPS_MAJUSCULE.
 */
trait MajusculeInitiale
{
    public static function bootMajusculeInitiale(): void
    {
        static::saving(function (self $modele): void {
            foreach (static::CHAMPS_MAJUSCULE as $champ) {
                $valeur = $modele->getAttribute($champ);

                if (is_string($valeur) && $valeur !== '') {
                    $modele->setAttribute($champ, Texte::majusculeInitiale($valeur));
                }
            }
        });
    }
}
