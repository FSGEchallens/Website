<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Publie (ou met à jour) les guides de formation PDF sur la page « Aide » (commande guides:publier).
 * Pour une nouvelle version des guides : ajouter une migration semblable (ou attendre la mise à jour de la nuit).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! app()->runningUnitTests()) {
            Artisan::call('guides:publier');
        }
    }

    public function down(): void
    {
        //
    }
};
