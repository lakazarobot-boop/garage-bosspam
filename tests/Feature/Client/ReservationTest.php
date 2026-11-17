<?php

namespace Tests\Feature\Client;

use App\Enums\StatutRendezVous;
use App\Enums\TypePrix;
use App\Enums\ZoneDeplacement;
use App\Exceptions\CreneauPris;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\BlockedPeriod;
use App\Models\Client;
use App\Models\Service;
use App\Models\Vehicle;
use App\Support\CalculCreneaux;
use App\Support\Reglages;
use App\Support\TransitionRendezVous;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Cahier M6 : prise de rendez-vous en cinq étapes. Critères 3, 4, 6, 7, 9 et 10.
 * Lundi 16 novembre 2026, 9 h ; heures de départ (mardi au samedi 8 h-18 h), préavis 24 h, pas de 30 min.
 */
class ReservationTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Vehicle $vehicule;

    private Service $huile;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
        $this->client = Client::factory()->actif()->create(['address_line' => '4521, rue Fabre', 'city' => 'Montréal', 'postal_code' => 'H2J 3V6']);
        $this->vehicule = Vehicle::factory()->for($this->client)->create();
        $this->huile = Service::query()->where('slug', 'changement-d-huile')->sole();
        $this->huile->forceFill(['price_type' => TypePrix::Fixe, 'price_cents' => 9000, 'show_price' => true])->save();
    }

    /** Parcourt les étapes 1 à 4 et rend la page du récapitulatif. */
    private function preparer(string $service, string $debut, array $adresse = []): void
    {
        $this->actingAs($this->client, 'client');
        $this->get(route('client.reservation.nouvelle'))->assertRedirect(route('client.reservation.etape', 'service'));
        $this->post(route('client.reservation.enregistrer', 'service'), ['service' => $service])->assertRedirect(route('client.reservation.etape', 'vehicule'));
        $this->post(route('client.reservation.enregistrer', 'vehicule'), ['vehicule' => $this->vehicule->ref])->assertRedirect(route('client.reservation.etape', 'adresse'));
        $this->post(route('client.reservation.enregistrer', 'adresse'), $adresse + ['address_line' => '4521, rue Fabre', 'city' => 'Montréal', 'postal_code' => 'h2j3v6'])
            ->assertRedirect(route('client.reservation.etape', 'date'));
        $this->post(route('client.reservation.enregistrer', 'date'), ['debut' => $debut])->assertRedirect(route('client.reservation.etape', 'recapitulatif'));
        $this->get(route('client.reservation.etape', 'recapitulatif'))->assertOk(); // le client voit l'estimation avant de confirmer
    }

    /** Critère 3 et 4 : seuls des créneaux libres ; service automatique → confirmé. */
    public function test_reserver_un_service_automatique(): void
    {
        $this->preparer('changement-d-huile', '2026-11-18 10:00');
        $this->get(route('client.reservation.etape', 'recapitulatif'))->assertOk()
            ->assertSee('Île de Montréal : déplacement gratuit')->assertSee('90,00', false)
            ->assertSee('Estimation — paiement sur place, aucun paiement en ligne.');

        $this->post(route('client.reservation.confirmer'), ['notes' => 'Code de la porte : 1234.', 'photos' => [UploadedFile::fake()->image('voyant.jpg')]])
            ->assertSessionHas('statut', 'C\'est noté : votre rendez-vous est confirmé.');

        $rdv = Appointment::sole();
        $this->assertSame(StatutRendezVous::Confirme, $rdv->status);
        $this->assertSame('2026-11-18 10:00', $rdv->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-11-18 11:00', $rdv->ends_at->format('Y-m-d H:i'));
        $this->assertSame(30, $rdv->buffer_minutes);
        $this->assertSame(9000, $rdv->price_cents);
        $this->assertSame(ZoneDeplacement::Ile, $rdv->travel_zone);
        $this->assertSame(0, $rdv->travel_fee_cents);
        $this->assertNull($rdv->tax_rates);
        $this->assertSame($this->vehicule->id, $rdv->vehicle_id);
        $this->assertSame(1, $rdv->photos()->count());
        $this->assertMatchesRegularExpression('/^RDV-[0-9A-Z]{6}$/', $rdv->ref);
        $this->assertSame('cree', AppointmentEvent::sole()->action);
        $this->assertNull(session('reservation'));
    }

    /** Critère 4 : service en confirmation manuelle → en attente. */
    public function test_un_service_manuel_reste_en_attente(): void
    {
        $this->preparer('diagnostic', '2026-11-18 14:00');
        $this->post(route('client.reservation.confirmer'))->assertSessionHas('statut', fn ($m) => str_contains($m, 'le garage va confirmer'));

        $this->assertSame(StatutRendezVous::EnAttente, Appointment::sole()->status);
    }

    /** Critère 3 : lundi, jour bloqué, créneau pris ou hors du pas : impossible, même en forgeant la requête. */
    public function test_seuls_les_creneaux_libres_passent(): void
    {
        BlockedPeriod::create(['starts_at' => '2026-11-20 00:00', 'ends_at' => '2026-11-21 00:00', 'reason' => 'Vacances']);
        Appointment::factory()->a('2026-11-18 10:00')->create();
        $this->preparer('changement-d-huile', '2026-11-18 14:00');

        foreach (['2026-11-23 10:00', '2026-11-20 10:00', '2026-11-18 10:00', '2026-11-18 10:15', '2026-11-16 15:00', '2026-11-17 08:00'] as $debut) {
            $this->post(route('client.reservation.enregistrer', 'date'), ['debut' => $debut])->assertSessionHasErrors('debut');
        }

        $page = $this->get(route('client.reservation.etape', ['date', 'jour' => '2026-11-18']))->assertOk();
        $page->assertSee('value="2026-11-18 14:00"', false)->assertDontSee('value="2026-11-18 10:00"', false);
        $this->get(route('client.reservation.etape', ['date', 'jour' => '2026-11-23']))->assertDontSee('value="2026-11-23', false);
    }

    /** Critère 10 : le créneau est revérifié sous verrou à l'envoi ; le second client voit « vient d'être pris ». */
    public function test_deux_reservations_du_meme_creneau_une_seule_reussit(): void
    {
        $this->preparer('changement-d-huile', '2026-11-18 10:00');

        // Pendant que ce client lit son récapitulatif, un autre prend le même créneau.
        $autre = Client::factory()->actif()->create();
        TransitionRendezVous::reserver($autre, $this->huile, null, ['address_line' => '1, rue A', 'city' => 'Montréal', 'postal_code' => 'H2X 1Y4'], Carbon::parse('2026-11-18 10:00'), null);

        $this->post(route('client.reservation.confirmer'))
            ->assertRedirect(route('client.reservation.etape', ['date', 'jour' => '2026-11-18']))
            ->assertSessionHas('erreur', 'Ce créneau vient d\'être pris. Choisissez-en un autre.');
        $this->assertSame(1, Appointment::count());

        $this->expectException(CreneauPris::class);
        TransitionRendezVous::reserver($this->client, $this->huile, null, ['address_line' => '1, rue A', 'city' => 'Montréal', 'postal_code' => 'H2X 1Y4'], Carbon::parse('2026-11-18 10:30'), null);
    }

    /** Critère 7 : hors de l'île, les frais réglés par le garage ; les taxes en vigueur sont copiées. */
    public function test_hors_de_l_ile_les_frais_et_les_taxes(): void
    {
        app(Reglages::class)->enregistrer(['deplacement.frais_hors_ile_cents' => 7500, 'taxes.actives' => true]);
        $this->preparer('changement-d-huile', '2026-11-18 10:00', ['address_line' => '1, boul. Saint-Martin', 'city' => 'Laval', 'postal_code' => 'H7N 1A1']);

        $this->get(route('client.reservation.etape', 'recapitulatif'))
            ->assertSee('Hors de l&#039;île : frais de déplacement de 75,00', false)
            ->assertSee('189,71', false); // (90 + 75) = 165 $ + TPS 8,25 $ + TVQ 16,46 $

        $this->post(route('client.reservation.confirmer'));
        $rdv = Appointment::sole();
        $this->assertSame(ZoneDeplacement::HorsIle, $rdv->travel_zone);
        $this->assertSame(7500, $rdv->travel_fee_cents);
        $this->assertSame(['tps' => 5000, 'tvq' => 9975], $rdv->tax_rates);

        // Un changement de prix plus tard ne touche pas le rendez-vous déjà pris (§ 2.3).
        $this->huile->forceFill(['price_cents' => 12_000])->save();
        app(Reglages::class)->enregistrer(['deplacement.frais_hors_ile_cents' => 9000]);
        $this->assertSame(18_971, $rdv->fresh()->estimation()->total());
    }

    /** Critère 6 : à plus de 48 h, le client modifie et le rendez-vous repasse en attente. */
    public function test_modifier_a_plus_de_48_heures_repasse_en_attente(): void
    {
        $rdv = $this->rdvConfirme('2026-11-20 10:00');
        $this->actingAs($this->client, 'client');

        $this->get(route('client.reservation.modifier', $rdv->ref))->assertRedirect(route('client.reservation.etape', 'recapitulatif'));
        // Son propre créneau reste proposé ; on le déplace d'une heure.
        $this->get(route('client.reservation.etape', ['date', 'jour' => '2026-11-20']))->assertSee('value="2026-11-20 10:00"', false);
        $this->post(route('client.reservation.enregistrer', 'date'), ['debut' => '2026-11-20 11:00'])->assertSessionHasNoErrors();
        $this->get(route('client.reservation.etape', 'recapitulatif'))->assertOk();
        $this->post(route('client.reservation.confirmer'))->assertSessionHas('statut', fn ($m) => str_contains($m, 'repasse en attente'));

        $rdv->refresh();
        $this->assertSame(StatutRendezVous::EnAttente, $rdv->status);
        $this->assertSame('2026-11-20 11:00', $rdv->starts_at->format('Y-m-d H:i'));
        $this->assertSame(1, Appointment::count());
        $evenement = $rdv->evenements()->first();
        $this->assertSame('modifie_par_client', $evenement->action);
        $this->assertContains('starts_at', $evenement->changes['champs']);
    }

    /** Critère 6 : à moins de 48 h, ni modification ni annulation en ligne. */
    public function test_a_moins_de_48_heures_il_faut_appeler(): void
    {
        $rdv = $this->rdvConfirme('2026-11-18 08:30'); // dans 47 h 30
        $this->actingAs($this->client, 'client');

        $this->get(route('client.rendez-vous.show', $rdv->ref))->assertSee('appelez le garage')->assertDontSee(route('client.reservation.modifier', $rdv->ref), false);
        $this->get(route('client.reservation.modifier', $rdv->ref))->assertSessionHas('erreur');
        $this->post(route('client.rendez-vous.annuler', $rdv->ref))->assertSessionHas('erreur');

        $this->assertSame(StatutRendezVous::Confirme, $rdv->fresh()->status);
    }

    public function test_annuler_a_plus_de_48_heures_libere_le_creneau(): void
    {
        $rdv = $this->rdvConfirme('2026-11-20 10:00');
        $this->actingAs($this->client, 'client')->post(route('client.rendez-vous.annuler', $rdv->ref))->assertSessionHas('statut', 'Rendez-vous annulé.');

        $this->assertSame(StatutRendezVous::Annule, $rdv->fresh()->status);
        $this->assertTrue(CalculCreneaux::estLibre($this->huile, Carbon::parse('2026-11-20 10:00')));
    }

    /** Critère 9 : le rendez-vous d'un autre client donne 404, partout. */
    public function test_le_rendez_vous_d_un_autre_client_reste_invisible(): void
    {
        $autre = Appointment::factory()->a('2026-11-20 10:00')->create();
        $this->actingAs($this->client, 'client');

        $this->get(route('client.rendez-vous.show', $autre->ref))->assertNotFound();
        $this->get(route('client.reservation.modifier', $autre->ref))->assertNotFound();
        $this->post(route('client.rendez-vous.annuler', $autre->ref))->assertNotFound();
        $this->get(route('client.rendez-vous'))->assertDontSee($autre->ref);

        // Ni en glissant le véhicule d'un autre dans le parcours.
        $this->get(route('client.reservation.nouvelle'));
        $this->post(route('client.reservation.enregistrer', 'service'), ['service' => 'changement-d-huile']);
        $this->post(route('client.reservation.enregistrer', 'vehicule'), ['vehicule' => Vehicle::factory()->create()->ref])->assertSessionHasErrors('vehicule');
        $this->assertSame(StatutRendezVous::Confirme, $autre->fresh()->status);
    }

    public function test_ajouter_un_vehicule_sans_quitter_le_parcours(): void
    {
        $this->actingAs($this->client, 'client');
        $this->get(route('client.reservation.nouvelle'));
        $this->post(route('client.reservation.enregistrer', 'service'), ['service' => 'changement-d-huile']);
        $this->post(route('client.reservation.enregistrer', 'vehicule'), [
            'action' => 'ajouter', 'nouveau_make' => 'Honda', 'nouveau_model' => 'Civic', 'nouveau_year' => '', 'nouveau_mileage' => '45 000',
        ])->assertRedirect(route('client.reservation.etape', 'adresse'));

        // Celui qui vient d'être ajouté : la fabrique tire parfois, elle aussi, une Civic (jamais chercher par le modèle).
        $civic = $this->client->vehicles()->whereKeyNot($this->vehicule->id)->sole();
        $this->assertSame(['Honda', 'Civic', 45_000], [$civic->make, $civic->model, $civic->mileage]);
        $this->assertSame(2, $this->client->vehicles()->count());
        $this->assertSame($civic->ref, session('reservation')['vehicule']);
    }

    public function test_un_service_suspendu_se_reserve_apres_la_reprise(): void
    {
        $pneus = Service::query()->where('slug', 'changement-de-pneus')->sole();
        $pneus->forceFill(['suspended_until' => '2026-11-27', 'suspension_message' => 'Reprise le 28.'])->save();

        $this->actingAs($this->client, 'client');
        $this->get(route('client.reservation.nouvelle'));
        $this->get(route('client.reservation.etape', 'service'))->assertSee('Réservable à partir du samedi 28 novembre 2026');
        $this->preparer('changement-de-pneus', '2026-11-28 10:00');
        $this->post(route('client.reservation.enregistrer', 'date'), ['debut' => '2026-11-27 10:00'])->assertSessionHasErrors('debut');
    }

    public function test_les_etapes_ne_se_sautent_pas(): void
    {
        $this->actingAs($this->client, 'client');
        $this->get(route('client.reservation.etape', 'date'))->assertRedirect(route('client.reservation.nouvelle'));
        $this->get(route('client.reservation.nouvelle'));
        $this->get(route('client.reservation.etape', 'recapitulatif'))->assertRedirect(route('client.reservation.etape', 'service'));
        $this->post(route('client.reservation.confirmer'))->assertRedirect(route('client.reservation.nouvelle'));
        $this->assertSame(0, Appointment::count());
    }

    private function rdvConfirme(string $debut): Appointment
    {
        return Appointment::factory()->for($this->client)->a($debut)->create([
            'service_id' => $this->huile->id, 'vehicle_id' => $this->vehicule->id, 'status' => StatutRendezVous::Confirme,
        ]);
    }
}
