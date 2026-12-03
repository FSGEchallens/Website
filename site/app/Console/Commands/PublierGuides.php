<?php

namespace App\Console\Commands;

use App\Models\DocumentMembre;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Publie les guides de formation (resources/guides, liste dans config/guides.php) sur la page « Aide ».
 * Un guide est retrouvé par son titre : créé s'il manque, son PDF remplacé seulement s'il a changé
 * (l'ancien est archivé au journal). Le descriptif et « Visible par » réglés sur le site sont conservés.
 * Lancée par une migration à chaque nouvelle version des guides, et chaque nuit par le planificateur.
 */
#[Signature('guides:publier')]
#[Description('Publie les guides de formation PDF sur la page Aide')]
class PublierGuides extends Command
{
    public function handle(): int
    {
        foreach (config('guides') as $fichier => $guide) {
            $source = resource_path('guides/'.$fichier);

            if (! is_file($source)) {
                $this->warn("Fichier introuvable : {$fichier}");

                continue;
            }

            $contenu = (string) file_get_contents($source);
            $etat = DB::transaction(fn () => $this->publier($fichier, $guide, $contenu));
            $this->line("{$guide['titre']} : {$etat}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array{titre: string, description: string, role_minimal: string}  $guide
     */
    private function publier(string $fichier, array $guide, string $contenu): string
    {
        $document = DocumentMembre::deLaRubrique('aide')->where('titre', $guide['titre'])->first();
        $etat = 'à jour';

        if ($document === null) {
            $document = new DocumentMembre(['titre' => $guide['titre'], 'description' => '<p>'.e($guide['description']).'</p>',
                'role_minimal' => $guide['role_minimal']]);
            $document->forceFill(['rubrique' => 'aide', 'ordre' => array_search($fichier, array_keys(config('guides')), true) + 1])->save();
            $etat = 'ajouté';
        }

        $ancien = $document->cheminFichier();
        $disque = Storage::disk(DocumentMembre::DISQUE);

        if ($ancien !== null && $disque->exists($ancien) && hash_equals(sha1((string) $disque->get($ancien)), sha1($contenu))) {
            return $etat;
        }

        if ($ancien !== null && $disque->exists($ancien)) {
            $document->archiverFichier('fichier', DocumentMembre::DISQUE, $ancien);
            $disque->delete($ancien);
        }

        $nom = 'document-'.$document->id.'-'.Str::slug(Str::limit($guide['titre'], 40, '')).'-'.Str::lower(Str::random(6)).'.pdf';
        $disque->put(DocumentMembre::DOSSIER.'/'.$nom, $contenu);
        $document->forceFill(['fichier' => $nom, 'nom_fichier' => 'FSG Echallens - '.$fichier])->save();
        $document->journaliserFichiersEnAttente();

        return $etat === 'ajouté' ? $etat : 'PDF remplacé';
    }
}
