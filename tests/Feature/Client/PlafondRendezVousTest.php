<?php

namespace Tests\Feature\Client;

use App\Enums\StatutRendezVous;
use App\Enums\TypePrix;
use App\Exceptions\PlafondAtteint;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Reglages;
use App\Support\TransitionRendezVous;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Plafond de rendez-vous à venir par client, en ligne (décision du créateur, 2026-11-17 : « 3 au plus ») ; le
 * garage n'y est pas soumis. Constat de la revue de Pat (étape 3, point 1) : un client retenait 14 créneaux.
 * Lundi 16 novembre 2026, 9 h ; heures de départ mardi au samedi 8 h-18 h, préavis 24 h.
 */
class PlafondRendezVousTest extends TestCase
{
    use RefreshDatabase;

    private const ADRESSE = ['address_line' => '4521, rue Fabre', 'city' => 'Montréal', 'postal_code' => 'H2J 3V6'];

    private Client $client;

    private Vehicle $vehicule;

    private Service $huile;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
        $this->client = Client::factory()->actif()->create(self::ADRESSE);
        $this->vehicule = Vehicle::factory()->for($this->client)->create();
        $this->huile = Service::query()->where('slug', 'changement-d-huile')->sole();
        $this->huile->forceFill(['price_type' => TypePrix::Fixe, 'price_cents' => 9000, 'show_price' => true])->save();
    }

    public function test_par_defaut_trois_rendez_vous_a_venir_au_plus(): void
    {
        $this->assertSame(3, reglage('rdv.plafond_a_venir'));

        $this->rdv('2026-11-18 10:00');
        $this->rdv('2026-11-19 10:00', StatutRendezVous::EnAttente);
        $this->rdv('2026-11-20 10:00', StatutRendezVous::Proposition);

        $this->actingAs($this->client, 'client')
            ->get(route('client.reservation.nouvelle'))
            ->assertRedirect(route('client.rendez-vous'))
            ->assertSessionHas('erreur', 'Vous avez déjà 3 rendez-vous à venir : c\'est le maximum en ligne. Pour en prendre un autre, appelez le garage au '.reglage('garage.telephone').', ou annulez-en un.');
        $this->assertFalse(session()->has('reservation'));

        // Les deux pages qui offrent le bouton le remplacent par le moyen d'en avoir un autre.
        foreach (['client.espace', 'client.rendez-vous'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertDontSee(route('client.reservation.nouvelle'), false)
                ->assertSee('Vous avez 3 rendez-vous à venir, le maximum en ligne.')
                ->assertSee('tel:'.reglage('garage.telephone_lien'), false);
        }
    }

    /** Ne comptent que les rendez-vous qui retiennent un créneau et ne sont pas commencés. */
    public function test_les_rendez_vous_passes_annules_ou_supprimes_ne_comptent_pas(): void
    {
        $this->rdv('2026-11-18 10:00');
        $this->rdv('2026-11-19 10:00', StatutRendezVous::EnAttente);
        $this->rdv('2026-11-10 10:00'); // passé, encore « confirmé »
        $this->rdv('2026-11-16 08:30'); // commencé ce matin
        $this->rdv('2026-11-20 10:00', StatutRendezVous::Annule);
        $this->rdv('2026-11-21 10:00', StatutRendezVous::Refuse);
        $this->rdv('2026-11-24 10:00', StatutRendezVous::Termine);
        $this->rdv('2026-11-25 10:00')->delete();
        Appointment::factory()->a('2026-11-26 10:00')->create(['service_id' => $this->huile->id]); // un autre client

        $this->actingAs($this->client, 'client')->get(route('client.espace'))
            ->assertSee(route('client.reservation.nouvelle'), false);

        $this->parcourir('2026-11-18 14:00');
        $this->post(route('client.reservation.confirmer'))->assertRedirect();
        $this->assertSame(3, $this->client->appointments()->aVenir()->count());

        $this->get(route('client.reservation.nouvelle'))->assertRedirect(route('client.rendez-vous'));
    }

    /** Un brouillon commencé sous le plafond ne le dépasse pas : la porte recompte sous verrou à « Confirmer ». */
    public function test_un_brouillon_ouvert_avant_le_plafond_est_refuse_a_la_confirmation(): void
    {
        $this->rdv('2026-11-18 10:00');
        $this->rdv('2026-11-19 10:00');
        $this->parcourir('2026-11-20 14:00');

        // Pendant ce temps, dans un autre onglet, le client prend un troisième rendez-vous.
        TransitionRendezVous::reserver($this->client, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-21 10:00'), null);

        $this->post(route('client.reservation.confirmer'), ['photos' => [UploadedFile::fake()->image('voyant.jpg')]])
            ->assertRedirect(route('client.rendez-vous'))
            ->assertSessionHas('erreur', fn ($message) => str_starts_with($message, 'Vous avez déjà 3 rendez-vous à venir'));

        $this->assertSame(3, $this->client->appointments()->count());
        $this->assertDatabaseCount('attachments', 0);
        $this->assertFalse(session()->has('reservation'));
    }

    public function test_la_porte_refuse_meme_sans_passer_par_le_parcours(): void
    {
        foreach (['2026-11-18 10:00', '2026-11-19 10:00', '2026-11-20 10:00'] as $debut) {
            TransitionRendezVous::reserver($this->client, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse($debut), null);
        }

        $this->expectException(PlafondAtteint::class);
        TransitionRendezVous::reserver($this->client, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-21 10:00'), null);
    }

    /** Le garage n'est pas soumis au plafond ; ses rendez-vous comptent pour ce que le client prend en ligne. */
    public function test_le_garage_peut_toujours_en_ajouter(): void
    {
        $garage = User::factory()->proprietaire()->create();

        foreach (['2026-11-18 10:00', '2026-11-19 10:00', '2026-11-20 10:00', '2026-11-21 10:00'] as $debut) {
            $rdv = TransitionRendezVous::reserver($this->client, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse($debut), null, $garage);
            $this->assertSame('garage', $rdv->source);
        }

        $this->assertSame(4, $this->client->appointments()->aVenir()->count());
        $this->assertTrue($this->client->plafondAtteint());
    }

    /** Plafond atteint, le client garde la main sur ses rendez-vous : modifier n'en ajoute pas. */
    public function test_modifier_un_rendez_vous_reste_possible_au_plafond(): void
    {
        $rdv = $this->rdv('2026-11-24 10:00');
        $this->rdv('2026-11-25 10:00');
        $this->rdv('2026-11-26 10:00');

        $this->actingAs($this->client, 'client')->get(route('client.reservation.modifier', $rdv->ref))
            ->assertRedirect(route('client.reservation.etape', 'recapitulatif'));
        $this->post(route('client.reservation.enregistrer', 'date'), ['debut' => '2026-11-24 14:00'])
            ->assertRedirect(route('client.reservation.etape', 'recapitulatif'));
        $this->get(route('client.reservation.etape', 'recapitulatif'))->assertOk();
        $this->post(route('client.reservation.confirmer'))->assertRedirect(route('client.rendez-vous.show', $rdv->ref));

        $this->assertSame('2026-11-24 14:00', $rdv->fresh()->starts_at->format('Y-m-d H:i'));
        $this->assertSame(3, $this->client->appointments()->count());
    }

    public function test_le_plafond_suit_le_reglage(): void
    {
        $this->rdv('2026-11-18 10:00');
        app(Reglages::class)->enregistrer(['rdv.plafond_a_venir' => 1]);

        $this->actingAs($this->client, 'client')->get(route('client.reservation.nouvelle'))
            ->assertSessionHas('erreur', fn ($message) => str_starts_with($message, 'Vous avez déjà un rendez-vous à venir : c\'est le maximum en ligne.'));
        $this->get(route('client.rendez-vous'))->assertSee('Vous avez un rendez-vous à venir, le maximum en ligne.');

        app(Reglages::class)->enregistrer(['rdv.plafond_a_venir' => 5]);
        $this->get(route('client.reservation.nouvelle'))->assertRedirect(route('client.reservation.etape', 'service'));
    }

    private function rdv(string $debut, StatutRendezVous $statut = StatutRendezVous::Confirme): Appointment
    {
        return Appointment::factory()->for($this->client)->a($debut)->create([
            'service_id' => $this->huile->id, 'vehicle_id' => $this->vehicule->id, 'status' => $statut,
        ]);
    }

    /** Étapes 1 à 4 puis l'affichage du récapitulatif (l'empreinte du prix montré est retenue). */
    private function parcourir(string $debut): void
    {
        $this->actingAs($this->client, 'client');
        $this->get(route('client.reservation.nouvelle'))->assertRedirect(route('client.reservation.etape', 'service'));
        $this->post(route('client.reservation.enregistrer', 'service'), ['service' => 'changement-d-huile']);
        $this->post(route('client.reservation.enregistrer', 'vehicule'), ['vehicule' => $this->vehicule->ref]);
        $this->post(route('client.reservation.enregistrer', 'adresse'), self::ADRESSE);
        $this->post(route('client.reservation.enregistrer', 'date'), ['debut' => $debut])->assertRedirect(route('client.reservation.etape', 'recapitulatif'));
        $this->get(route('client.reservation.etape', 'recapitulatif'))->assertOk();
    }
}
