<?php

namespace Tests\Feature;

use App\Enums\ActionJournal;
use App\Enums\Permission;
use App\Enums\StatutRendezVous;
use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\Garage\SuppressionDemandee;
use App\Support\PiecesJointes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Étape 6 (cahier § 7 « Loi 25 », modélisation § 2.5 et § 5) : exportation et suppression des données d'un client.
 * Lundi 16 novembre 2026, 9 h.
 */
class Loi25Test extends TestCase
{
    use RefreshDatabase;

    private User $proprietaire;

    private Client $client;

    private Vehicle $vehicule;

    private Appointment $rdv;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withoutDefer();
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
        $this->proprietaire = User::factory()->proprietaire()->create();
        $this->client = Client::factory()->actif()->create(['first_name' => 'Annie', 'internal_notes' => 'Paie toujours en retard.', 'password' => 'mot-de-passe-123']);
        $this->vehicule = Vehicle::factory()->for($this->client)->create(['make' => 'Kia', 'model' => 'Soul']);
        $this->rdv = Appointment::factory()->for($this->client)->a('2026-11-10 10:00')->create([
            'service_id' => Service::query()->where('slug', 'changement-d-huile')->sole()->id, 'vehicle_id' => $this->vehicule->id,
            'status' => StatutRendezVous::Termine, 'internal_notes' => 'Bougie fêlée.', 'client_notes' => 'Bruit à gauche.',
        ]);
        PiecesJointes::enregistrer(UploadedFile::fake()->image('voyant.jpg'), $this->rdv);
        PiecesJointes::enregistrer(UploadedFile::fake()->image('auto.jpg'), $this->vehicule);
    }

    public function test_le_client_voit_et_telecharge_ses_donnees_sans_notes_internes(): void
    {
        $autre = Client::factory()->actif()->create(['first_name' => 'Zoé']);
        $this->actingAs($this->client, 'client');

        $json = $this->get(route('client.donnees.json'))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="mes-donnees-'.strtolower($this->client->ref).'.json"')->getContent();
        $donnees = json_decode($json, true);

        $this->assertSame(['Annie', 'Kia'], [$donnees['profil']['prenom'], $donnees['vehicules'][0]['marque']]);
        $this->assertSame('Bruit à gauche.', $donnees['rendez_vous'][0]['votre_mot']);
        $this->assertCount(1, $donnees['rendez_vous'][0]['photos']);
        foreach (['Paie toujours', 'Bougie', 'mot-de-passe', 'access_code', 'Zoé', $autre->ref] as $interdit) {
            $this->assertStringNotContainsString($interdit, $json);
        }

        $this->get(route('client.donnees'))->assertOk()->assertSee('Kia')->assertSee('Bruit à gauche.')->assertDontSee('Bougie');
    }

    public function test_demander_puis_annuler_la_suppression(): void
    {
        Notification::fake();
        $this->actingAs($this->client, 'client');

        $this->post(route('client.suppression'), ['mot_de_passe_suppression' => 'faux'])->assertSessionHasErrorsIn('suppression', 'mot_de_passe_suppression');
        $this->assertNull($this->client->fresh()->deletion_requested_at);

        $this->post(route('client.suppression'), ['mot_de_passe_suppression' => 'mot-de-passe-123'])
            ->assertRedirect(route('client.profil'))->assertSessionHas('statut', fn ($m) => str_contains($m, 'au plus tard le mercredi 16 décembre 2026'));
        $this->assertNotNull($this->client->fresh()->deletion_requested_at);
        Notification::assertSentTo($this->proprietaire, SuppressionDemandee::class);
        $this->assertTrue(ActivityLog::query()->where('action', ActionJournal::ClientSuppressionDemandee->value)->exists());

        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.clients.show', $this->client))->assertSee('a demandé la suppression de son compte');

        $this->actingAs($this->client, 'client')->delete(route('client.suppression.annuler'))->assertSessionHas('statut');
        $this->assertNull($this->client->fresh()->deletion_requested_at);
    }

    public function test_seul_le_proprietaire_exporte_et_supprime(): void
    {
        $employe = User::factory()->avecDroits([Permission::Clients, Permission::RendezVous])->create();
        $this->actingAs($employe, 'garage');

        $this->get(route('garage.clients.donnees', $this->client))->assertForbidden();
        $this->delete(route('garage.clients.detruire', $this->client), ['confirmation' => $this->client->ref])->assertForbidden();
        $this->get(route('garage.clients.show', $this->client))->assertDontSee('Supprimer définitivement');
        $this->assertNotNull($this->client->fresh());

        $json = $this->actingAs($this->proprietaire, 'garage')->get(route('garage.clients.donnees', $this->client))->assertOk()->getContent();
        $this->assertStringContainsString('Paie toujours en retard.', $json); // demande d'accès : tout, notes internes comprises
        $this->assertStringContainsString('Bougie fêlée.', $json);
        $this->assertStringNotContainsString('mot-de-passe', $json);
    }

    public function test_la_suppression_definitive_detruit_tout_et_ne_garde_que_des_nombres(): void
    {
        $demande = new ServiceRequest;
        $demande->forceFill([
            'first_name' => 'Annie', 'last_name' => 'X', 'email' => $this->client->email, 'phone' => '514-555-0100',
            'city' => 'Montréal', 'consent_at' => now(), 'privacy_policy_version' => 'v1', 'status' => 'convertie', 'client_id' => $this->client->id, 'last_exchange_at' => now(),
        ])->save();
        PiecesJointes::enregistrer(UploadedFile::fake()->image('demande.jpg'), $demande);
        DB::table('notifications')->insert(['id' => (string) str()->uuid(), 'type' => 'x', 'notifiable_type' => 'user', 'notifiable_id' => $this->proprietaire->id,
            'data' => json_encode(['titre' => 'Rendez-vous', 'client_ref' => $this->client->ref]), 'created_at' => now(), 'updated_at' => now()]);
        $fichiers = Attachment::query()->pluck('path')->all();
        $this->assertCount(3, $fichiers);

        $this->actingAs($this->proprietaire, 'garage');
        $this->delete(route('garage.clients.detruire', $this->client), ['confirmation' => 'CL-AUTRE'])->assertSessionHasErrorsIn('destruction', 'confirmation');
        $this->assertNotNull($this->client->fresh());

        $this->delete(route('garage.clients.detruire', $this->client), ['confirmation' => $this->client->ref])
            ->assertRedirect(route('garage.clients'))->assertSessionHas('statut', fn ($m) => str_contains($m, '1 véhicule(s), 1 rendez-vous et 3 photo(s)'));

        $this->assertNull(Client::withTrashed()->find($this->client->id));
        $this->assertSame([0, 0, 0, 0, 0], [Vehicle::withTrashed()->count(), Appointment::withTrashed()->count(), Attachment::withTrashed()->count(), ServiceRequest::count(), DB::table('notifications')->count()]);
        foreach ($fichiers as $chemin) {
            Storage::disk('local')->assertMissing($chemin);
        }

        $this->assertSame(1, (int) DB::table('monthly_stats')->where(['month' => '2026-11-01', 'service_name' => 'Changement d\'huile', 'status' => 'termine'])->value('count'));
        $journal = ActivityLog::query()->where('action', ActionJournal::ClientDetruit->value)->sole();
        $this->assertEquals(['client' => $this->client->ref, 'clients' => 1, 'vehicules' => 1, 'rendez_vous' => 1, 'photos' => 3, 'demandes' => 1], $journal->details); // MySQL réordonne les clés d'un JSON
    }
}
