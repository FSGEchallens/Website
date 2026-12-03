<?php

namespace Tests\Feature;

use App\Console\Commands\CompleterParticipantsJs;
use App\Models\DocumentMembre;
use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GuidesEtChampsJsTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_guides_sont_publies_une_fois_puis_remplaces_seulement_s_ils_changent(): void
    {
        Storage::fake(DocumentMembre::DISQUE);

        $this->artisan('guides:publier')->assertSuccessful();
        $guides = DocumentMembre::deLaRubrique('aide')->dansLOrdre()->get();
        $this->assertSame(['Guide des notes de frais', 'Guide des moniteurs', 'Guide du comité'], $guides->pluck('titre')->all());
        $this->assertSame(['membre', 'moniteur', 'comite'], $guides->pluck('role_minimal')->all());
        Storage::disk(DocumentMembre::DISQUE)->assertExists($guides[0]->cheminFichier());

        // Relancée sans changement : rien n'est recréé ni remplacé, et « Visible par » réglé sur le site est gardé.
        $guides[0]->update(['role_minimal' => 'moniteur']);
        $fichier = $guides[0]->fichier;
        $this->artisan('guides:publier')->expectsOutputToContain('Guide des notes de frais : à jour')->assertSuccessful();
        $this->assertSame(3, DocumentMembre::deLaRubrique('aide')->count());
        $this->assertSame([$fichier, 'moniteur'], [$guides[0]->fresh()->fichier, $guides[0]->fresh()->role_minimal]);

        // Fichier différent sur le site : il est remplacé par la version du dépôt.
        Storage::disk(DocumentMembre::DISQUE)->put($guides[0]->cheminFichier(), '%PDF- ancienne version');
        $this->artisan('guides:publier')->expectsOutputToContain('Guide des notes de frais : PDF remplacé')->assertSuccessful();
        $this->assertNotSame($fichier, $guides[0]->fresh()->fichier);
    }

    public function test_completer_nationalite_langue_et_sexe_d_apres_le_prenom(): void
    {
        $lea = Participant::factory()->create(['prenom' => 'Léa', 'sexe' => null, 'nationalite' => null, 'langue_maternelle' => null]);
        $jean = Participant::factory()->create(['prenom' => 'Jean-Marc', 'sexe' => null, 'nationalite' => null, 'langue_maternelle' => null]);
        $camille = Participant::factory()->create(['prenom' => 'Camille', 'sexe' => null, 'nationalite' => null, 'langue_maternelle' => null]);
        $deja = Participant::factory()->create(['prenom' => 'Zoé', 'sexe' => 'h', 'nationalite' => 'autre', 'langue_maternelle' => 'DE']);

        $this->artisan('participants:completer-js')->expectsOutputToContain('Camille')->assertSuccessful();

        $this->assertSame(['f', 'CH', 'FR'], [$lea->fresh()->sexe, $lea->fresh()->nationalite, $lea->fresh()->langue_maternelle]);
        $this->assertSame('h', $jean->fresh()->sexe);
        $this->assertNull($camille->fresh()->sexe);
        // Les valeurs déjà saisies ne sont jamais écrasées.
        $this->assertSame(['h', 'autre', 'DE'], [$deja->fresh()->sexe, $deja->fresh()->nationalite, $deja->fresh()->langue_maternelle]);
        $this->assertNull(CompleterParticipantsJs::sexeDuPrenom('Dominique'));
        $this->assertSame('f', CompleterParticipantsJs::sexeDuPrenom('  Marie Claire '));
    }
}
