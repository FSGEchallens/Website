<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Cours\GestionCours;
use App\Livewire\Site\ContactMoniteur;
use App\Mail\MessageContact;
use App\Models\Cours;
use App\Models\Groupe;
use App\Models\User;
use App\Services\Altcha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class GroupeMediasEtContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_logo_et_photos_d_un_groupe(): void
    {
        Storage::fake('local');
        $groupe = Groupe::factory()->create(['nom' => 'Parent-enfant']);

        Livewire::actingAs(User::factory()->avecRole(Role::Comite)->create())
            ->test(GestionCours::class)
            ->call('modifierGroupe', $groupe->id)
            ->set('logoGroupe', UploadedFile::fake()->image('logo.png', 800, 600))
            ->set('nouvellesPhotosGroupe', [UploadedFile::fake()->image('a.jpg', 2400, 1600), UploadedFile::fake()->image('b.jpg', 800, 600)])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $groupe->refresh();
        $this->assertCount(2, $groupe->photos);
        $this->assertNotNull($groupe->logo);
        [$largeur] = getimagesizefromstring(Storage::disk('local')->get('groupes/'.$groupe->logo));
        $this->assertSame(400, $largeur);

        $this->get($groupe->urlLogo())->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($groupe->urlPhoto(1, miniature: true))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->get(route('groupes.show', $groupe->slug))
            ->assertSee('x-data="carrousel(2, 5)"', false)
            ->assertSee($groupe->urlLogo(), false);

        // Photos d'un groupe masqué : réservées au comité.
        $groupe->update(['visible' => false]);
        $this->get($groupe->urlPhoto(0))->assertOk();
        auth()->logout();
        $this->get($groupe->urlPhoto(0))->assertNotFound();
    }

    public function test_ecrire_au_moniteur_sans_afficher_son_adresse(): void
    {
        Mail::fake();
        $altcha = Mockery::mock(Altcha::class);
        $altcha->shouldReceive('verifier')->andReturn(true);
        $this->app->instance(Altcha::class, $altcha);

        $moniteur = User::factory()->avecRole(Role::Moniteur)->create(['prenom' => 'Léa', 'nom' => 'Fictive', 'email_prive' => 'lea.privee@exemple.ch']);
        $autre = User::factory()->create(['email_prive' => 'autre@exemple.ch']);
        $groupe = Groupe::factory()->create(['nom' => 'Agrès test']);
        Cours::factory()->for($groupe)->create(['moniteurs' => [$moniteur->id]]);

        $this->get(route('groupes.show', $groupe->slug))->assertDontSee('lea.privee@exemple.ch');

        $composant = Livewire::test(ContactMoniteur::class, ['groupeId' => $groupe->id])
            // Une personne qui n'est pas moniteur de ce groupe ne peut pas être contactée.
            ->call('ecrireA', $autre->id)
            ->assertSet('moniteurId', null)
            ->call('ecrireA', $moniteur->id)
            ->assertSet('moniteurId', $moniteur->id)
            ->assertSee('Écrire à Léa Fictive')
            ->assertDontSee('lea.privee@exemple.ch')
            ->assertSet('sujet', 'Agrès test');

        session()->put('contact.debut', now()->subMinute()->timestamp);

        $composant->set('prenom', 'Paul')->set('nom', 'Parent')->set('email', 'paul@exemple.ch')
            ->set('message', 'Bonjour, mon fils peut-il faire un essai ?')
            ->set('altcha', 'preuve')
            ->set('reponse', (string) session('contact.reponse'))
            ->call('envoyer')
            ->assertHasNoErrors()
            ->assertSet('envoye', true);

        Mail::assertSent(MessageContact::class, fn (MessageContact $mail) => $mail->hasTo('lea.privee@exemple.ch')
            && str_contains((string) $mail->donnees['contexte'], 'Léa Fictive'));
    }
}
