<?php

namespace App\Console\Commands;

use App\Services\FusionFamilles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Fusionne les familles en double (même e-mail, prénom et nom du représentant légal) et les gymnastes en double
 * dans une même famille. Relançable sans risque.
 */
#[Signature('familles:fusionner')]
#[Description('Fusionne les représentants légaux et les gymnastes en double')]
class FusionnerFamilles extends Command
{
    public function handle(FusionFamilles $fusion): int
    {
        ['familles' => $familles, 'gymnastes' => $gymnastes] = $fusion->toutFusionner();
        $this->info("Familles fusionnées : {$familles}. Gymnastes fusionnés : {$gymnastes}.");

        return self::SUCCESS;
    }
}
