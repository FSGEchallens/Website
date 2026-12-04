<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Fusionne une fois les représentants légaux en double (même e-mail, prénom et nom) et les gymnastes en double
 * (commande familles:fusionner, relançable).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! app()->runningUnitTests()) {
            Artisan::call('familles:fusionner');
        }
    }

    public function down(): void
    {
        //
    }
};
