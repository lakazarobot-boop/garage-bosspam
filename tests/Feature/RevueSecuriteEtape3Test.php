<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\StatutRendezVous;
use App\Enums\TypePrix;
use App\Enums\ZoneDeplacement;
use App\Models\Appointment;
use App\Models\AppointmentProposal;
use App\Models\BlockedPeriod;
use App\Models\Client;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\CalculCreneaux;
use App\Support\TransitionRendezVous;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Non-régression de la relecture de Pat sur l'étape 3 (2026-11-16). Lundi 16 novembre 2026, 9 h. */
class RevueSecuriteEtape3Test extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Vehicle $vehicule;

    private Service $huile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
        $this->client = Client::factory()->actif()->create();
        $this->vehicule = Vehicle::factory()->for($this->client)->create();
        $this->huile = Service::query()->where('slug', 'changement-d-huile')->sole();
        $this->huile->forceFill(['price_type' => TypePrix::Fixe, 'price_cents' => 9000, 'show_price' => true])->save();
    }

    private function rdv(string $debut, array $autres = []): Appointment
    {
        return Appointment::factory()->for($this->client)->a($debut)->create($autres + [
            'service_id' => $this->huile->id, 'vehicle_id' => $this->vehicule->id, 'price_cents' => 9000, 'status' => StatutRendezVous::Confirme,
        ]);
    }

    /** Ouvre la modification, change l'heure, affiche le récapitulatif, confirme. */
    private function deplacer(Appointment $rdv, string $nouveau): void
    {
        $this->actingAs($this->client, 'client');
        $this->get(route('client.reservation.modifier', $rdv->ref));
        $this->post(route('client.reservation.enregistrer', 'date'), ['debut' => $nouveau])->assertSessionHasNoErrors();
        $this->get(route('client.reservation.etape', 'recapitulatif'))->assertOk();
        $this->post(route('client.reservation.confirmer'));
    }

    /** D3 : une modification garde les montants figés, corrections du garage comprises. */
    public function test_une_modification_garde_les_montants_figes(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00', [
            'travel_zone' => ZoneDeplacement::HorsIle, 'travel_fee_cents' => 2500, 'price_cents' => 15_000, // corrigés par le garage
            'address_line' => '1, boul. Saint-Martin', 'city' => 'Laval', 'postal_code' => 'H7N 1A1', 'tax_rates' => ['tps' => 5000, 'tvq' => 9975],
        ]);
        $this->huile->forceFill(['price_cents' => 12_000])->save(); // le tarif change ensuite

        $this->deplacer($rdv, '2026-11-20 11:00');

        $rdv->refresh();
        $this->assertSame('2026-11-20 11:00', $rdv->starts_at->format('Y-m-d H:i'));
        $this->assertSame(15_000, $rdv->price_cents);
        $this->assertSame(2500, $rdv->travel_fee_cents);
        $this->assertSame(['tps' => 5000, 'tvq' => 9975], $rdv->tax_rates);
        $this->assertSame(StatutRendezVous::EnAttente, $rdv->status);
    }

    /** D3 : changer de service prend le tarif du jour de ce service ; changer de zone, les frais de la nouvelle zone. */
    public function test_changer_de_service_ou_de_zone_reprend_les_valeurs_du_jour(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00', ['travel_fee_cents' => 0]);
        $freins = Service::query()->where('slug', 'changement-de-freins')->sole();
        $freins->forceFill(['price_type' => TypePrix::APartirDe, 'price_cents' => 20_000, 'show_price' => true])->save();

        $this->actingAs($this->client, 'client');
        $this->get(route('client.reservation.modifier', $rdv->ref));
        $this->post(route('client.reservation.enregistrer', 'service'), ['service' => 'changement-de-freins']);
        $this->post(route('client.reservation.enregistrer', 'adresse'), ['address_line' => '1, boul. Saint-Martin', 'city' => 'Laval', 'postal_code' => 'H7N 1A1']);
        $this->post(route('client.reservation.enregistrer', 'date'), ['debut' => '2026-11-20 13:00']);
        $this->get(route('client.reservation.etape', 'recapitulatif'))->assertSee('à partir de 200,00', false);
        $this->post(route('client.reservation.confirmer'));

        $rdv->refresh();
        $this->assertSame($freins->id, $rdv->service_id);
        $this->assertSame(20_000, $rdv->price_cents);
        $this->assertSame(TypePrix::APartirDe, $rdv->price_type);
        $this->assertSame(6000, $rdv->travel_fee_cents);
        $this->assertSame(90, (int) $rdv->starts_at->diffInMinutes($rdv->ends_at));
    }

    /** D2 : un prix qui change entre le récapitulatif et « Confirmer » renvoie au récapitulatif, avec un message. */
    public function test_un_prix_qui_change_avant_la_confirmation_est_signale(): void
    {
        $this->actingAs($this->client, 'client');
        $this->get(route('client.reservation.nouvelle'));
        $this->post(route('client.reservation.enregistrer', 'service'), ['service' => 'changement-d-huile']);
        $this->post(route('client.reservation.enregistrer', 'vehicule'), ['vehicule' => $this->vehicule->ref]);
        $this->post(route('client.reservation.enregistrer', 'adresse'), ['address_line' => '1, rue A', 'city' => 'Montréal', 'postal_code' => 'H2X 1Y4']);
        $this->post(route('client.reservation.enregistrer', 'date'), ['debut' => '2026-11-18 10:00']);
        $this->get(route('client.reservation.etape', 'recapitulatif'))->assertSee('90,00', false);

        $this->huile->forceFill(['price_cents' => 12_000])->save();
        $this->post(route('client.reservation.confirmer'))
            ->assertRedirect(route('client.reservation.etape', 'recapitulatif'))
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'vient de changer'));
        $this->assertSame(0, Appointment::count());

        $this->get(route('client.reservation.etape', 'recapitulatif'))->assertSee('120,00', false);
        $this->post(route('client.reservation.confirmer'))->assertSessionHas('statut');
        $this->assertSame(12_000, Appointment::sole()->price_cents);
    }

    /** D4 : « à partir de » reste « à partir de » sur la fiche du rendez-vous. */
    public function test_a_partir_de_sur_la_fiche_du_rendez_vous(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00', ['price_type' => TypePrix::APartirDe, 'price_cents' => 8000]);

        $this->actingAs($this->client, 'client')->get(route('client.rendez-vous.show', $rdv->ref))
            ->assertSee('à partir de 80,00', false);
    }

    /** D5 : « Enregistrer » sans rien changer ne retire pas la confirmation. */
    public function test_une_modification_vide_ne_change_rien(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00');
        $this->actingAs($this->client, 'client');
        $this->get(route('client.reservation.modifier', $rdv->ref));
        $this->get(route('client.reservation.etape', 'recapitulatif'));
        $this->post(route('client.reservation.confirmer'))->assertSessionHas('statut', 'Aucun changement : votre rendez-vous reste tel quel.');

        $this->assertSame(StatutRendezVous::Confirme, $rdv->fresh()->status);
        $this->assertSame(0, $rdv->evenements()->count());
    }

    /** D6 : ni étape hors ordre ni mot de passe en tableau ne donnent une erreur 500. */
    public function test_saisies_forgees_sans_erreur_500(): void
    {
        $this->actingAs($this->client, 'client');
        $this->get(route('client.reservation.nouvelle'));
        $this->post(route('client.reservation.enregistrer', 'date'), ['debut' => '2026-11-18 10:00'])
            ->assertRedirect(route('client.reservation.etape', 'service'));

        $this->put(route('client.profil.courriel'), ['email' => 'x@exemple.test', 'mot_de_passe_courriel' => ['x']])->assertSessionHasErrors('mot_de_passe_courriel', null, 'courriel');
        $this->put(route('client.profil.mot-de-passe'), ['mot_de_passe_actuel' => ['x'], 'password' => 'nouveau-mot-solide', 'password_confirmation' => 'nouveau-mot-solide'])
            ->assertSessionHasErrors('mot_de_passe_actuel', null, 'motDePasse');
    }

    /** E4a : la porte des rendez-vous refuse le véhicule d'un autre client, quel que soit l'appelant. */
    public function test_la_porte_refuse_le_vehicule_d_un_autre_client(): void
    {
        $this->expectException(\DomainException::class);
        TransitionRendezVous::reserver($this->client, $this->huile, Vehicle::factory()->create(),
            ['address_line' => '1, rue A', 'city' => 'Montréal', 'postal_code' => 'H2X 1Y4'], Carbon::parse('2026-11-18 10:00'), null);
    }

    /** E4c : la proposition d'un rendez-vous annulé ou supprimé ne bloque plus rien. */
    public function test_une_proposition_orpheline_ne_bloque_rien(): void
    {
        $annule = $this->rdv('2026-11-19 08:00', ['status' => StatutRendezVous::Annule]);
        $supprime = $this->rdv('2026-11-19 14:00', ['status' => StatutRendezVous::Proposition]);
        AppointmentProposal::query()->create(['appointment_id' => $annule->id, 'starts_at' => '2026-11-18 10:00', 'ends_at' => '2026-11-18 11:00', 'status' => 'en_attente']);
        AppointmentProposal::query()->create(['appointment_id' => $supprime->id, 'starts_at' => '2026-11-18 14:00', 'ends_at' => '2026-11-18 15:00', 'status' => 'en_attente']);
        $supprime->delete();

        $this->assertTrue(CalculCreneaux::estLibre($this->huile, Carbon::parse('2026-11-18 10:00')));
        $this->assertTrue(CalculCreneaux::estLibre($this->huile, Carbon::parse('2026-11-18 14:00')));
    }

    /** E4d : bloquer une période qui contient des rendez-vous demande une confirmation et les nomme. */
    public function test_bloquer_sur_des_rendez_vous_pris_demande_confirmation(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00');
        $this->actingAs(User::factory()->avecDroits([Permission::Calendrier])->create(), 'garage');
        $donnees = ['type' => 'jours', 'date_debut' => '2026-11-20', 'date_fin' => '2026-11-20', 'reason' => 'Journée pleine'];

        $this->from(route('garage.fermetures'))->post(route('garage.fermetures.store'), $donnees)
            ->assertRedirect(route('garage.fermetures'))
            ->assertSessionHas('conflits', fn ($c) => count($c) === 1 && $c[0]['ref'] === $rdv->ref);
        $this->assertSame(0, BlockedPeriod::count());

        $this->post(route('garage.fermetures.store'), $donnees + ['bloquer_quand_meme' => '1'])
            ->assertSessionHas('statut', fn ($m) => str_contains($m, $rdv->ref));
        $this->assertSame(1, BlockedPeriod::count());
        $this->assertSame(StatutRendezVous::Confirme, $rdv->fresh()->status); // bloquer n'annule rien
    }

    /** D1 : rattacher une demande à un client connu n'ajoute son véhicule que si le garage le coche. */
    public function test_rattacher_une_demande_n_ajoute_pas_le_vehicule_d_office(): void
    {
        $demande = $this->demande();
        $proprietaire = User::factory()->proprietaire()->create();

        $this->actingAs($proprietaire, 'garage')->get(route('garage.demandes.show', $demande))
            ->assertSee('la fiche diffère par le nom', false)->assertSee('Ajouter aussi le véhicule');
        $this->post(route('garage.demandes.convertir', $demande))->assertRedirect(route('garage.clients.show', $this->client));
        $this->assertSame(1, $this->client->vehicles()->count());

        $autre = $this->demande();
        $this->post(route('garage.demandes.convertir', $autre), ['ajouter_vehicule' => '1']);
        $this->assertSame(['Lada'], $this->client->vehicles()->where('make', 'Lada')->pluck('make')->all());
    }

    private function demande(): ServiceRequest
    {
        $demande = new ServiceRequest;
        $demande->forceFill([
            'first_name' => 'Inconnu', 'last_name' => 'Pirate', 'email' => $this->client->email, 'phone' => '514-555-0100', 'city' => 'Montréal',
            'vehicle_make' => 'Lada', 'vehicle_model' => 'Niva', 'vehicle_year' => 1985, 'preferred_period' => 'des_que_possible',
            'consent_at' => now(), 'privacy_policy_version' => 'test', 'status' => 'nouvelle', 'last_exchange_at' => now(),
        ])->save();

        return $demande;
    }
}
