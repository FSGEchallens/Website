<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Informations à télécharger » de l'espace membre : titre, descriptif, lien et/ou PDF.
 * Visibles par les membres connectés, gérées par le comité.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents_membres', function (Blueprint $table) {
            $table->id();
            $table->string('titre', 150);
            $table->text('description')->nullable();
            $table->string('lien', 2000)->nullable();
            $table->string('fichier', 255)->nullable();
            $table->string('nom_fichier', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents_membres');
    }
};
