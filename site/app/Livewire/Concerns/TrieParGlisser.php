<?php

namespace App\Livewire\Concerns;

/**
 * Glisser-déposer (directive « wire:sort » de Livewire 4) dans une liste de fichiers (photos, logos…) :
 * l'élément déplacé prend la place indiquée (0 = premier). Un élément inconnu est ignoré.
 */
trait TrieParGlisser
{
    /**
     * @param  array<int, string>  $liste
     * @return array<int, string>
     */
    protected function placerDansListe(array $liste, string $element, int $position): array
    {
        $sans = array_values(array_filter($liste, fn ($valeur) => $valeur !== $element));

        if (count($sans) === count($liste)) {
            return $liste;
        }

        array_splice($sans, max(0, min($position, count($sans))), 0, [$element]);

        return $sans;
    }
}
