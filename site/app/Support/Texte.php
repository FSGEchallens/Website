<?php

namespace App\Support;

/**
 * Petites mises en forme de texte.
 */
class Texte
{
    /**
     * Première lettre en majuscule, le reste inchangé (« de Rham » → « De Rham »), espaces autour retirés.
     */
    public static function majusculeInitiale(string $texte): string
    {
        $texte = trim($texte);

        return mb_strtoupper(mb_substr($texte, 0, 1)).mb_substr($texte, 1);
    }
}
