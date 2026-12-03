<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Gymnastes déjà inscrits : nationalité CH, langue maternelle FR et sexe d'après le prénom (commande participants:completer-js).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! app()->runningUnitTests()) {
            Artisan::call('participants:completer-js');
        }
    }

    public function down(): void
    {
        //
    }
};
