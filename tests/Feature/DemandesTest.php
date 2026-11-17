<?php

namespace Tests\Feature;

use App\Enums\ActionJournal;
use App\Enums\Permission;
use App\Enums\StatutClient;
use App\Enums\StatutDemande;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Cahier M2 : formulaire de demande du visiteur, boîte « Demandes » du garage. Critère 11. */
class DemandesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function formulaire(array $autres = []): array
    {
        return $autres + [
            'first_name' => 'Marc', 'last_name' => 'Tremblay', 'email' => 'Marc.Tremblay@Exemple.test', 'phone' => '(438) 555 0142',
            'city' => 'Laval', 'postal_code' => 'h7n1a1', 'vehicle_make' => 'Mazda', 'vehicle_model' => 'CX-5', 'vehicle_year' => '2019',
            'service' => 'changement-de-freins', 'preferred_period' => 'cette_semaine', 'message' => 'Ça grince au freinage.', 'consentement' => '1',
        ];
    }

    private function demande(array $autres = []): ServiceRequest
    {
        $this->post(route('demande.store'), $this->formulaire($autres))->assertRedirect(route('demande.merci'));

        return ServiceRequest::query()->latest('id')->first();
    }

    public function test_un_visiteur_envoie_une_demande_avec_photo(): void
    {
        $this->get(route('demande'))->assertOk()->assertSee('Envoyer ma demande', false);

        $this->post(route('demande.store'), $this->formulaire(['photos' => [UploadedFile::fake()->image('frein.jpg')]]))
            ->assertRedirect(route('demande.merci'));

        $demande = ServiceRequest::sole();
        $this->assertSame(StatutDemande::Nouvelle, $demande->status);
        $this->assertSame('marc.tremblay@exemple.test', $demande->email);
        $this->assertSame('438-555-0142', $demande->phone);
        $this->assertSame('H7N 1A1', $demande->postal_code);
        $this->assertSame('changement-de-freins', $demande->service->slug);
        $this->assertNotNull($demande->consent_at);
        $this->assertSame(config('garage.politique_version'), $demande->privacy_policy_version);
        $this->assertSame(1, $demande->photos()->count());
        $this->assertMatchesRegularExpression('/^DEM-[0-9A-Z]{6}$/', $demande->ref);
        $this->followingRedirects()->post(route('demande.store'), $this->formulaire())->assertSee('DEM-', false);
    }

    public function test_consentement_obligatoire_et_robots_ecartes(): void
    {
        $this->post(route('demande.store'), $this->formulaire(['consentement' => null]))->assertSessionHasErrors('consentement');
        $this->post(route('demande.store'), $this->formulaire(['site_web' => 'http://spam.example']))->assertRedirect(route('demande.merci'));
        $this->post(route('demande.store'), $this->formulaire(['phone' => '123']))->assertSessionHasErrors('phone');

        $this->assertSame(0, ServiceRequest::count());
    }

    public function test_les_envois_sont_limites(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('demande.store'), $this->formulaire(['consentement' => null]));
        }

        $this->post(route('demande.store'), $this->formulaire())->assertStatus(429);
        $this->assertSame(0, ServiceRequest::count());
    }

    /** Critère 11 : le garage convertit la demande en client en un clic (fiche, véhicule, code). */
    public function test_convertir_en_client_en_un_clic(): void
    {
        $demande = $this->demande();
        $employe = User::factory()->avecDroits([Permission::RendezVous, Permission::Clients])->create();

        $this->actingAs($employe, 'garage')->get(route('garage.demandes'))->assertOk()->assertSee('Marc Tremblay');
        $this->get(route('garage.demandes.show', $demande))->assertOk()->assertSee('Hors de l&#039;île', false)->assertSee('Convertir en client');

        $reponse = $this->post(route('garage.demandes.convertir', $demande));

        $client = Client::sole();
        $reponse->assertRedirect(route('garage.clients.show', $client));
        $this->assertSame(StatutClient::Invite, $client->status);
        $this->assertSame('demande', $client->source);
        $this->assertSame('marc.tremblay@exemple.test', $client->email);
        $this->assertSame('Laval', $client->city);
        $this->assertNotNull($client->codeAcces());
        $this->assertSame('CX-5', $client->vehicles()->sole()->model);
        $this->assertNull($client->vehicles()->sole()->mileage);

        $demande->refresh();
        $this->assertSame(StatutDemande::Convertie, $demande->status);
        $this->assertSame($client->id, $demande->client_id);
        $this->assertSame($employe->id, $demande->handled_by_user_id);
        $this->assertSame(1, ActivityLog::query()->where('action', ActionJournal::DemandeConvertie)->count());

        $this->get(route('garage.clients.show', $client))->assertSee('CX-5')->assertSee($demande->ref);
        $this->post(route('garage.demandes.convertir', $demande))->assertSessionHas('erreur'); // déjà traitée
        $this->assertSame(1, Client::count());
    }

    public function test_une_demande_d_un_client_connu_lui_est_rattachee(): void
    {
        $existant = Client::factory()->actif()->create(['email' => 'marc.tremblay@exemple.test']);
        $demande = $this->demande();

        $this->actingAs(User::factory()->proprietaire()->create(), 'garage')
            ->post(route('garage.demandes.convertir', $demande))
            ->assertRedirect(route('garage.clients.show', $existant));

        $this->assertSame(1, Client::count());
        $this->assertSame($existant->id, $demande->fresh()->client_id);
        $this->assertSame(StatutClient::Actif, $existant->fresh()->status);
    }

    public function test_convertir_exige_aussi_le_droit_clients(): void
    {
        $demande = $this->demande();
        $this->actingAs(User::factory()->avecDroits([Permission::RendezVous])->create(), 'garage');

        $this->get(route('garage.demandes.show', $demande))->assertSee('demande aussi le droit « Clients »', false);
        $this->post(route('garage.demandes.convertir', $demande))->assertForbidden();
        $this->assertSame(0, Client::count());
    }

    public function test_sans_le_droit_demandes_tout_est_ferme(): void
    {
        $demande = $this->demande();
        $this->actingAs(User::factory()->avecDroits([Permission::Clients, Permission::Services])->create(), 'garage');

        $this->get(route('garage.demandes'))->assertForbidden();
        $this->get(route('garage.demandes.show', $demande))->assertForbidden();
        $this->post(route('garage.demandes.convertir', $demande))->assertForbidden();
        $this->post(route('garage.demandes.refuser', $demande), ['motif' => 'x'])->assertForbidden();
        $this->post(route('garage.demandes.archiver', $demande))->assertForbidden();
        $this->assertSame(StatutDemande::Nouvelle, $demande->fresh()->status);
    }

    public function test_refuser_avec_motif_et_archiver(): void
    {
        $refusee = $this->demande();
        $archivee = $this->demande(['email' => 'autre@exemple.test']);
        $this->actingAs(User::factory()->avecDroits([Permission::RendezVous])->create(), 'garage');

        $this->post(route('garage.demandes.refuser', $refusee), ['motif' => ''])->assertSessionHasErrors('motif');
        $this->post(route('garage.demandes.refuser', $refusee), ['motif' => 'Nous ne faisons pas la carrosserie.'])->assertRedirect(route('garage.demandes'));
        $this->post(route('garage.demandes.archiver', $archivee))->assertRedirect(route('garage.demandes'));

        $this->assertSame(StatutDemande::Refusee, $refusee->fresh()->status);
        $this->assertSame('Nous ne faisons pas la carrosserie.', $refusee->fresh()->refusal_reason);
        $this->assertSame(StatutDemande::Archivee, $archivee->fresh()->status);
        $journal = ActivityLog::query()->where('action', ActionJournal::DemandeRefusee)->sole();
        $this->assertStringNotContainsString('carrosserie', json_encode($journal->details)); // le motif n'entre pas au journal
        $this->get(route('garage.demandes', ['statut' => 'refusee']))->assertSee('Marc Tremblay');
    }

    public function test_photos_de_la_demande_reservees_au_droit_demandes(): void
    {
        $this->post(route('demande.store'), $this->formulaire(['photos' => [UploadedFile::fake()->image('frein.jpg')]]));
        $photo = ServiceRequest::sole()->photos()->sole();

        $this->actingAs(User::factory()->avecDroits([Permission::RendezVous])->create(), 'garage')->get(route('garage.photo', $photo->ref))->assertOk();
        $this->actingAs(User::factory()->avecDroits([Permission::Clients])->create(), 'garage')->get(route('garage.photo', $photo->ref))->assertForbidden();
        $this->actingAs(Client::factory()->actif()->create(), 'client')->get(route('client.photo', $photo->ref))->assertNotFound();
    }
}
