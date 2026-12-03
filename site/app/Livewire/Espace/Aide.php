<?php

namespace App\Livewire\Espace;

use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * « Aide » (fin du menu de gauche) : guides de formation en PDF (notes de frais, moniteurs, comité…). Même
 * fonctionnement que « Informations à télécharger » ; chaque guide indique qui peut le voir.
 */
#[Title('Aide')]
class Aide extends InformationsATelecharger
{
    #[Locked]
    public string $rubrique = 'aide';
}
