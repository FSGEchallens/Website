<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * IBAN valable : 2 lettres (pays), 2 chiffres de contrôle, 11 à 30 caractères, clé modulo 97 correcte
 * (norme ISO 13616). Les espaces sont ignorés. Suisse : 21 caractères (CH93 0076 2011 6238 5295 7).
 */
class Iban implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::valide((string) $value)) {
            $fail('Cet IBAN n’est pas valable. Vérifiez-le sur votre carte bancaire ou votre e-banking (ex. CH93 0076 2011 6238 5295 7).');
        }
    }

    public static function nettoyer(string $iban): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $iban));
    }

    /**
     * Par groupes de 4 : « CH93 0076 2011 6238 5295 7 ».
     */
    public static function formater(?string $iban): ?string
    {
        return $iban === null || $iban === '' ? null : trim(chunk_split(self::nettoyer($iban), 4, ' '));
    }

    public static function valide(string $iban): bool
    {
        $iban = self::nettoyer($iban);

        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) !== 1 || (str_starts_with($iban, 'CH') && strlen($iban) !== 21)) {
            return false;
        }

        // Les 4 premiers caractères passent à la fin, les lettres deviennent des nombres (A = 10 … Z = 35).
        $nombre = '';
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $caractere) {
            $nombre .= ctype_alpha($caractere) ? (string) (ord($caractere) - 55) : $caractere;
        }

        $reste = 0;
        foreach (str_split($nombre, 7) as $morceau) {
            $reste = (int) (($reste.$morceau) % 97);
        }

        return $reste === 1;
    }
}
