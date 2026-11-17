<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\StatutRendezVous;
use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\Client\AvisConservation;
use App\Support\Conservation;
use App\Support\PiecesJointes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Étape 6 (cahier § 7.1, critère 15 ; modélisation § 2.5) : destructions automatiques et page « Conservation ».
 * Aujourd'hui : lundi 16 novembre 2026.
 */
class ConservationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->withoutDefer();
        $this->travelTo(Carbon::parse('2026-11-16 04:00'));
    }

    /** Critère 15 : avis à 35 mois, destruction à 36 mois (avis envoyé depuis 30 jours), jamais sans avis. */
    public function test_compte_inactif_avise_puis_detruit(): void
    {
        $vieux = $this->client('2023-12-10'); // ~35 mois
        $actif = $this->client('2026-10-01');
        $demande = $this->client('2023-12-10', ['deletion_requested_at' => now()]);

        $resultat = Conservation::aviser();
        $this->assertSame(['avis' => 1], $resultat['counts']);
        Notification::assertSentTo($vieux, AvisConservation::class, fn ($n, $canaux) => $canaux === ['mail']);
        Notification::assertNotSentTo([$actif, $demande], AvisConservation::class);
        $this->assertSame(['avis' => 0], Conservation::aviser()['counts']); // une seule fois

        // 30 jours plus tard (36 mois passés) : détruit.
        $this->travelTo(Carbon::parse('2026-12-17 04:00'));
        $this->assertSame(1, Conservation::purger()['counts']['comptes_inactifs']);
        $this->assertNull(Client::withTrashed()->find($vieux->id));
        $this->assertNotNull($actif->fresh());
    }

    public function test_un_compte_ancien_sans_avis_n_est_jamais_detruit_et_une_connexion_le_sauve(): void
    {
        $sansAvis = $this->client('2023-01-01');
        $avise = $this->client('2023-01-01', ['retention_notice_sent_at' => now()->subDays(10)]);
        $avise->noterActivite(); // il s'est connecté : l'avis tombe

        $this->assertSame(0, Conservation::purger()['counts']['comptes_inactifs']);
        $this->assertNotNull($sansAvis->fresh());
        $this->assertNull($avise->fresh()->retention_notice_sent_at);
    }

    public function test_suppression_demandee_faite_a_30_jours(): void
    {
        $presque = $this->client('2026-11-01', ['deletion_requested_at' => now()->subDays(29)]);
        $du = $this->client('2026-11-01', ['deletion_requested_at' => now()->subDays(30)]);

        $this->assertSame(1, Conservation::purger()['counts']['suppressions_demandees']);
        $this->assertNull(Client::withTrashed()->find($du->id));
        $this->assertNotNull($presque->fresh());
    }

    public function test_demandes_photos_corbeille_employes_et_journal(): void
    {
        $client = $this->client('2026-11-01');
        $vehicule = Vehicle::factory()->for($client)->create();
        $service = Service::query()->first();
        $ancien = Appointment::factory()->for($client)->a('2025-11-10 10:00')->create(['service_id' => $service->id, 'status' => StatutRendezVous::Termine]);
        $recent = Appointment::factory()->for($client)->a('2026-11-02 10:00')->create(['service_id' => $service->id, 'status' => StatutRendezVous::Termine]);
        $photoAncienne = PiecesJointes::enregistrer(UploadedFile::fake()->image('a.jpg'), $ancien);
        $photoRecente = PiecesJointes::enregistrer(UploadedFile::fake()->image('b.jpg'), $recent);

        $vieilleDemande = $this->demande('refusee', now()->subMonths(24)->subDay());
        $photoDemande = PiecesJointes::enregistrer(UploadedFile::fake()->image('d.jpg'), $vieilleDemande);
        $convertie = $this->demande('convertie', now()->subMonths(30));
        $neuve = $this->demande('nouvelle', now()->subMonths(3));

        $jete = Vehicle::factory()->for($client)->create();
        $jete->delete();
        $jete->forceFill(['deleted_at' => now()->subDays(31)])->saveQuietly();
        $photoJetee = PiecesJointes::enregistrer(UploadedFile::fake()->image('c.jpg'), $vehicule);
        $photoJetee->delete();
        $photoJetee->forceFill(['deleted_at' => now()->subDays(31)])->saveQuietly();

        $parti = User::factory()->avecDroits([Permission::Calendrier])->create(['is_active' => false, 'deactivated_at' => now()->subMonths(13)]);
        $proprietaire = User::factory()->proprietaire()->create();
        ActivityLog::query()->forceCreate(['action' => 'client.cree', 'created_at' => now()->subMonths(13)]);
        ActivityLog::query()->forceCreate(['action' => 'client.cree', 'created_at' => now()->subMonths(2)]);

        $resultat = Conservation::purger();

        $this->assertSame([1, 1, 1, 1, 1, 1], [$resultat['counts']['demandes'], $resultat['counts']['photos_rendez_vous'], $resultat['counts']['vehicules_corbeille'],
            $resultat['counts']['photos_corbeille'], $resultat['counts']['employes_partis'], $resultat['counts']['journal']]);
        $this->assertSame([], $resultat['errors']);
        $this->assertEqualsCanonicalizing([$convertie->id, $neuve->id], ServiceRequest::query()->pluck('id')->all());
        Storage::disk('local')->assertMissing([$photoAncienne->path, $photoDemande->path, $photoJetee->path]);
        Storage::disk('local')->assertExists($photoRecente->path);
        $this->assertNull(Vehicle::withTrashed()->find($jete->id));
        $this->assertNull(User::find($parti->id));
        $this->assertNotNull($proprietaire->fresh());
        $this->assertSame(1, ActivityLog::count());

        // Le passage est journalisé en nombres seulement.
        $passage = DB::table('retention_runs')->where('task', 'confidentialite:purger')->sole();
        $this->assertStringNotContainsString($client->email, $passage->counts.$passage->errors);
        $this->assertSame(1, json_decode($passage->counts, true)['demandes']);
    }

    public function test_la_page_conservation_au_proprietaire_seulement(): void
    {
        $this->client('2026-11-01', ['deletion_requested_at' => now()->subDays(5), 'first_name' => 'Rémi']);
        Conservation::purger();

        $this->actingAs(User::factory()->avecDroits([Permission::Parametres])->create(), 'garage')
            ->get(route('garage.conservation'))->assertForbidden();

        $this->actingAs(User::factory()->proprietaire()->create(), 'garage')->get(route('garage.conservation'))->assertOk()
            ->assertSee('36 mois sans activité')->assertSee('Rémi')->assertSee('au plus tard le')
            ->assertSee('Destructions · lundi 16 novembre 2026')->assertSee('Rien à faire.');
    }

    // ------------------------------------------------------------------ outils

    private function client(string $activite, array $autres = []): Client
    {
        $client = Client::factory()->actif()->create($autres);
        $client->forceFill(['last_activity_at' => Carbon::parse($activite)] + array_intersect_key($autres, array_flip(['retention_notice_sent_at', 'deletion_requested_at'])))->saveQuietly();

        return $client->fresh();
    }

    private function demande(string $statut, Carbon $dernierEchange): ServiceRequest
    {
        $demande = new ServiceRequest;
        $demande->forceFill(['first_name' => 'Léa', 'last_name' => 'Roy', 'email' => 'lea'.uniqid().'@exemple.test', 'phone' => '514-555-0199',
            'city' => 'Montréal', 'consent_at' => $dernierEchange, 'privacy_policy_version' => 'v1', 'status' => $statut, 'last_exchange_at' => $dernierEchange])->save();

        return $demande;
    }
}
