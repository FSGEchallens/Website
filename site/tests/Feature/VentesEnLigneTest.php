<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Boutique\FormulaireCommande;
use App\Livewire\Ventes\GestionVentes;
use App\Mail\ConfirmationCommande;
use App\Mail\LienAchat;
use App\Models\Commande;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class VentesEnLigneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.secret' => 'sk_test_factice', 'services.stripe.webhook_secret' => 'whsec_factice']);
    }

    private function comite(): User
    {
        return User::factory()->avecRole(Role::Comite)->create();
    }

    public function test_commander_ouvre_la_page_de_paiement_stripe(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_123', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_123'])]);
        $vente = Vente::factory()->create(['titre' => 'Vidéo du spectacle', 'prix' => 30, 'quantite_max' => 3]);

        $this->get(route('boutique.vente', $vente->slug))->assertOk()->assertSee('Vidéo du spectacle')->assertSee('CHF 30.–');

        // Faute de frappe dans la confirmation de l'adresse : refusé, aucune commande.
        Livewire::test(FormulaireCommande::class, ['venteId' => $vente->id])
            ->set('prenom', 'Paul')->set('nom', 'Parent')->set('email', 'paul@exemple.ch')->set('email_confirmation', 'paul@exmple.ch')
            ->call('commander')->assertHasErrors(['email_confirmation' => 'same'])->assertHasNoErrors('email')->assertSee('Les deux adresses e-mail ne sont pas identiques.');
        $this->assertSame(0, Commande::count());

        Livewire::test(FormulaireCommande::class, ['venteId' => $vente->id])
            ->set('prenom', 'Paul')->set('nom', 'Parent')->set('email', 'Paul@Exemple.ch')->set('email_confirmation', ' paul@exemple.ch')->set('quantite', 2)
            ->assertSee('CHF 60.–')
            ->call('commander')
            ->assertHasNoErrors()
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');

        Http::assertSent(fn (Request $requete) => str_ends_with((string) $requete['success_url'], '?paiement={CHECKOUT_SESSION_ID}'));

        $commande = Commande::sole();
        $this->assertSame(Commande::EN_ATTENTE, $commande->statut);
        $this->assertSame('60.00', $commande->montant);
        $this->assertSame('paul@exemple.ch', $commande->email);
        $this->assertSame('cs_test_123', $commande->stripe_session_id);

        Http::assertSent(fn (Request $requete) => $requete['line_items'][0]['price_data']['unit_amount'] === 3000
            && $requete['line_items'][0]['quantity'] === 2
            && $requete['line_items'][0]['price_data']['currency'] === 'chf'
            && $requete['client_reference_id'] === $commande->reference
            && $requete->hasHeader('Authorization', 'Bearer sk_test_factice'));
    }

    public function test_quantite_maximale_et_vente_fermee(): void
    {
        Http::fake();
        $vente = Vente::factory()->create(['quantite_max' => 2]);

        Livewire::test(FormulaireCommande::class, ['venteId' => $vente->id])
            ->set('prenom', 'Paul')->set('nom', 'Parent')->set('email', 'paul@exemple.ch')->set('email_confirmation', 'paul@exemple.ch')->set('quantite', 3)
            ->call('commander')
            ->assertHasErrors('quantite');

        $vente->update(['ouverte' => false]);
        $this->get(route('boutique.vente', $vente->slug))->assertNotFound();
        $this->actingAs($this->comite())->get(route('boutique.vente', $vente->slug))->assertOk()->assertSee('Aperçu pour le comité');

        $this->assertSame(0, Commande::count());
        Http::assertNothingSent();
    }

    public function test_le_retour_apres_paiement_confirme_la_commande(): void
    {
        Mail::fake();
        $commande = Commande::factory()->create(['stripe_session_id' => 'cs_test_9']);
        Http::fake(['api.stripe.com/v1/checkout/sessions/cs_test_9' => Http::response([
            'id' => 'cs_test_9', 'client_reference_id' => $commande->reference, 'payment_status' => 'paid', 'payment_intent' => 'pi_123',
        ])]);

        $this->get(route('boutique.merci', $commande->reference).'?paiement=cs_test_9')
            ->assertOk()
            ->assertSee('Merci pour votre commande');

        $commande->refresh();
        $this->assertTrue($commande->estPayee());
        $this->assertSame('pi_123', $commande->stripe_paiement_id);
        Mail::assertSent(ConfirmationCommande::class, fn ($mail) => $mail->hasTo($commande->email));

        // Une autre session ne peut pas valider cette commande.
        $autre = Commande::factory()->create(['stripe_session_id' => 'cs_test_autre']);
        $this->get(route('boutique.merci', $autre->reference).'?paiement=cs_test_9')->assertSee('Paiement en cours de confirmation');
        $this->assertFalse($autre->fresh()->estPayee());
    }

    public function test_notification_stripe_signee(): void
    {
        Mail::fake();
        $commande = Commande::factory()->create(['stripe_session_id' => 'cs_test_w']);
        $contenu = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_w', 'client_reference_id' => $commande->reference, 'payment_status' => 'paid', 'payment_intent' => 'pi_w',
        ]]]);
        $temps = time();
        $signature = 't='.$temps.',v1='.hash_hmac('sha256', $temps.'.'.$contenu, 'whsec_factice');

        // Signature fausse : refusée.
        $this->call('POST', route('stripe.webhook'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$temps.',v1=faux', 'CONTENT_TYPE' => 'application/json'], $contenu)->assertStatus(400);
        $this->assertFalse($commande->fresh()->estPayee());

        // Signature correcte (envoyée deux fois : un seul e-mail).
        foreach ([1, 2] as $fois) {
            $this->call('POST', route('stripe.webhook'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $contenu)->assertOk();
        }

        $this->assertTrue($commande->fresh()->estPayee());
        Mail::assertSent(ConfirmationCommande::class, 1);
    }

    public function test_le_comite_gere_les_ventes_et_envoie_le_lien(): void
    {
        Mail::fake();
        $comite = $this->comite();

        Livewire::actingAs($comite)->test(GestionVentes::class)
            ->call('ajouter')
            ->set('titre', 'Vidéo du spectacle 2027')
            ->set('prix', '30')
            ->set('ouverte', true)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $vente = Vente::sole();
        $this->assertSame('video-du-spectacle-2027', $vente->slug);

        $payee = Commande::factory()->payee()->for($vente)->create(['email' => 'a@exemple.ch', 'quantite' => 2, 'montant' => 60]);
        Commande::factory()->for($vente)->create(['email' => 'pas-paye@exemple.ch']);

        $composant = Livewire::actingAs($comite)->test(GestionVentes::class)
            ->assertSee('a@exemple.ch')
            ->assertDontSee('pas-paye@exemple.ch')
            ->assertSee('wire:poll.30s', false)
            ->assertSee('Rafraîchir')
            ->call('envoyerLiens')
            ->assertSee('Indiquez d’abord le lien');

        $vente->update(['lien_produit' => 'https://exemple.ch/video']);
        $composant->call('envoyerLiens')->assertSee('Le lien a été envoyé à 1 commande(s).');

        Mail::assertSent(LienAchat::class, 1);
        Mail::assertSent(LienAchat::class, fn ($mail) => $mail->hasTo('a@exemple.ch'));
        $this->assertNotNull($payee->fresh()->lien_envoye_le);

        // Export CSV des commandes payées.
        $export = $this->actingAs($comite)->get(route('ventes.export', $vente));
        $export->assertOk();
        $this->assertStringContainsString('a@exemple.ch', $export->streamedContent());
        $this->assertStringNotContainsString('pas-paye@exemple.ch', $export->streamedContent());
    }

    public function test_photo_du_produit_sous_la_description(): void
    {
        Storage::fake('local');
        $vente = Vente::factory()->create(['description' => '<p>La vidéo complète.</p>']);

        Livewire::actingAs($this->comite())->test(GestionVentes::class)
            ->call('modifier', $vente->id)
            ->set('photo', UploadedFile::fake()->image('affiche.jpg', 2400, 1600))
            ->call('enregistrer')
            ->assertHasNoErrors();

        $vente->refresh();
        $this->assertNotNull($vente->photo);
        auth()->logout();

        $this->get(route('boutique.vente', $vente->slug))->assertSeeInOrder(['La vidéo complète.', $vente->urlPhoto()], false);
        $this->get($vente->urlPhoto())->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // Vente fermée : photo réservée au comité.
        $vente->update(['ouverte' => false]);
        $this->get($vente->urlPhoto())->assertNotFound();
    }

    public function test_qr_code_de_la_page_de_commande(): void
    {
        $vente = Vente::factory()->create(['slug' => 'video-spectacle']);
        $comite = $this->comite();

        Livewire::actingAs($comite)->test(GestionVentes::class)->call('choisir', $vente->id)
            ->assertSee(route('ventes.qr', [$vente, 'svg']), false);

        $svg = $this->actingAs($comite)->get(route('ventes.qr', [$vente, 'svg']));
        $svg->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('<svg', $svg->getContent());

        $png = $this->actingAs($comite)->get(route('ventes.qr', [$vente, 'png', 'telecharger' => 1]));
        $png->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Content-Disposition', 'attachment; filename="qr-code-video-spectacle.png"');
        [$largeur] = getimagesizefromstring($png->getContent());
        $this->assertSame(1000, $largeur);

        $this->actingAs(User::factory()->avecRole(Role::Moniteur)->create())->get(route('ventes.qr', [$vente, 'png']))->assertForbidden();
    }

    public function test_les_commandes_jamais_payees_sont_effacees_apres_2_jours(): void
    {
        $ancienne = Commande::factory()->create(['created_at' => now()->subDays(3)]);
        $recente = Commande::factory()->create(['created_at' => now()->subHours(5)]);
        $payee = Commande::factory()->payee()->create(['created_at' => now()->subDays(30)]);

        $this->artisan('model:prune', ['--model' => [Commande::class]])->assertSuccessful();

        $this->assertNull(Commande::find($ancienne->id));
        $this->assertNotNull(Commande::find($recente->id));
        $this->assertNotNull(Commande::find($payee->id));
    }

    public function test_la_gestion_est_reservee_au_comite(): void
    {
        $this->actingAs(User::factory()->avecRole(Role::Moniteur)->create())->get(route('ventes.gestion'))->assertForbidden();
    }
}
