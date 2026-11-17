<?php

namespace Tests\Feature;

use App\Enums\StatutClient;
use App\Enums\StatutRendezVous;
use App\Enums\TypePrix;
use App\Enums\ZoneDeplacement;
use App\Exceptions\CreneauPris;
use App\Models\Appointment;
use App\Models\AppointmentProposal;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\CalculCreneaux;
use App\Support\TransitionRendezVous;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\EnvoieLaVersionAffichee;
use Tests\TestCase;

/**
 * Non-régression de la relecture de Pat sur l'étape 4 (commit 59950a1) : un test par défaut corrigé.
 * Lundi 16 novembre 2026, 9 h ; heures provisoires mardi au samedi 8 h-18 h.
 */
class RevueSecuriteEtape4Test extends TestCase
{
    use EnvoieLaVersionAffichee, RefreshDatabase;

    private const ADRESSE = ['address_line' => '4521, rue Fabre', 'city' => 'Montréal', 'postal_code' => 'H2J 3V6'];

    private User $proprietaire;

    private Client $client;

    private Vehicle $vehicule;

    private Service $huile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
        $this->proprietaire = User::factory()->proprietaire()->create();
        $this->client = Client::factory()->actif()->create(self::ADRESSE);
        $this->vehicule = Vehicle::factory()->for($this->client)->create(['mileage' => 120000]);
        $this->huile = Service::query()->where('slug', 'changement-d-huile')->sole();
        $this->huile->forceFill(['price_type' => TypePrix::Fixe, 'price_cents' => 9000, 'show_price' => true, 'duration_minutes' => 60, 'buffer_minutes' => 30])->save();
    }

    /** C1 (critique) : la durée SAISIE par le garage est celle qui est écrite, plus courte ou plus longue. */
    public function test_c1_la_duree_saisie_est_celle_qui_est_ecrite(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        $this->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => '2026-11-18', 'heure' => '10:00', 'duree' => 180]))->assertSessionHasNoErrors();
        $long = Appointment::query()->sole();
        $this->assertSame('2026-11-18 13:00', $long->ends_at->format('Y-m-d H:i'));
        $this->assertFalse(CalculCreneaux::estLibre($this->huile, Carbon::parse('2026-11-18 11:30')));

        // Court : 30 min à 9 h 30 juste avant un rendez-vous de 10 h 30 (9 h 30-10 h, puis 30 min de route).
        $this->rdv('2026-11-19 10:30');
        $this->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => '2026-11-19', 'heure' => '09:30', 'duree' => 30]))->assertSessionHasNoErrors();
        $this->assertSame('2026-11-19 10:00', Appointment::query()->where('starts_at', '2026-11-19 09:30')->sole()->ends_at->format('Y-m-d H:i'));

        // Changer de service en modification : la durée tapée l'emporte aussi.
        $freins = Service::query()->where('slug', 'changement-de-freins')->sole();
        $this->put(route('garage.rendez-vous.update', $long), $this->formulaire(['service' => $freins->slug, 'date' => '2026-11-18', 'heure' => '10:00', 'duree' => 45, 'mode' => 'appliquer']))->assertSessionHasNoErrors();
        $this->assertSame([$freins->id, '2026-11-18 10:45'], [$long->fresh()->service_id, $long->fresh()->ends_at->format('Y-m-d H:i')]);
    }

    /** P1 (majeur) : le client qui déplace un rendez-vous allongé par le garage est contrôlé sur cette durée. */
    public function test_p1_le_client_deplace_avec_la_duree_fixee_par_le_garage(): void
    {
        $rdv = $this->rdv('2026-11-24 10:00', StatutRendezVous::Confirme, ['ends_at' => '2026-11-24 13:00']); // 3 h, fixées par le garage
        $this->rdv('2026-11-25 12:00');
        $this->actingAs($this->client, 'client');

        $this->assertFalse(CalculCreneaux::estLibre($this->huile, Carbon::parse('2026-11-25 10:00'), $rdv, $rdv->dureeMinutes(), $rdv->buffer_minutes));
        $this->expectException(CreneauPris::class);
        TransitionRendezVous::modifierParClient($rdv, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-25 10:00'), null);
    }

    /** P2 et P3 (majeur, mineur) : rien n'est écrit par-dessus une version que le garage n'a pas vue. */
    public function test_p2_p3_une_version_perimee_est_refusee(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00', StatutRendezVous::EnAttente);
        $vue = $rdv->fresh()->empreinte();

        $this->actingAs($this->client, 'client');
        TransitionRendezVous::modifierParClient($rdv, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-21 14:00'), 'Samedi plutôt.');

        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-20', 'heure' => '10:00', 'mode' => 'appliquer', 'notes_internes' => 'Filtre.', 'version' => $vue]))
            ->assertRedirect(route('garage.rendez-vous.show', $rdv))->assertSessionHas('erreur', fn ($m) => str_starts_with($m, 'Ce rendez-vous a changé pendant que vous le regardiez'));
        $this->post(route('garage.rendez-vous.accepter', $rdv), ['version' => $vue])->assertSessionHas('erreur');

        $rdv->refresh();
        $this->assertSame(['2026-11-21 14:00', StatutRendezVous::EnAttente, null], [$rdv->starts_at->format('Y-m-d H:i'), $rdv->status, $rdv->internal_notes]);
        $this->post(route('garage.rendez-vous.accepter', $rdv))->assertSessionHas('statut'); // avec la version affichée
        $this->post(route('garage.rendez-vous.accepter', $this->rdv('2026-11-24 10:00', StatutRendezVous::EnAttente)), ['version' => ''])->assertSessionHasErrors('version');
    }

    /** P4 (mineur) : le client répond à la proposition qu'il a vue, pas à celle qui l'a remplacée. */
    public function test_p4_proposition_remplacee_entre_temps(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00');
        $this->actingAs($this->proprietaire, 'garage')->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-19', 'heure' => '14:00', 'mode' => 'proposer']));
        $vue = AppointmentProposal::query()->sole()->id;

        $this->actingAs($this->client, 'client')->get(route('client.rendez-vous.show', $rdv->ref))->assertSee('name="proposition" value="'.$vue.'"', false);
        $this->actingAs($this->proprietaire, 'garage')->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-21', 'heure' => '09:00', 'mode' => 'proposer']));

        $this->actingAs($this->client, 'client')->post(route('client.rendez-vous.proposition.accepter', $rdv->ref), ['proposition' => $vue])
            ->assertSessionHas('erreur', 'Le garage vient de changer sa proposition : relisez-la avant de répondre.');
        $this->assertSame([StatutRendezVous::Proposition, '2026-11-20 10:00'], [$rdv->fresh()->status, $rdv->fresh()->starts_at->format('Y-m-d H:i')]);
    }

    /** P5 (mineur) : bloquer une période signale les dates proposées ; le client ne peut plus accepter dedans. */
    public function test_p5_periode_bloquee_sur_une_date_proposee(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00');
        $this->actingAs($this->proprietaire, 'garage')->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-19', 'heure' => '14:00', 'mode' => 'proposer']));

        $periode = ['type' => 'jours', 'date_debut' => '2026-11-19', 'date_fin' => '2026-11-19', 'reason' => 'Congé'];
        $this->post(route('garage.fermetures.store'), $periode)
            ->assertSessionHas('conflits', fn (array $c) => $c[0]['ref'] === $rdv->ref && $c[0]['statut'] === 'autre date proposée, en attente du client');
        $this->post(route('garage.fermetures.store'), $periode + ['bloquer_quand_meme' => '1'])->assertSessionHas('statut', fn ($m) => str_contains($m, 'Autres dates proposées dans la période'));

        $this->actingAs($this->client, 'client')->post(route('client.rendez-vous.proposition.accepter', $rdv->ref))
            ->assertSessionHas('erreur', 'Cette date n\'est plus disponible : le garage va vous recontacter.');
        $this->assertSame(StatutRendezVous::Proposition, $rdv->fresh()->status);
    }

    /** P6 (décision, prise par moi) : on ne propose pas à un client qui ne peut pas répondre en ligne. */
    public function test_p6_pas_de_proposition_a_un_client_sans_compte_actif(): void
    {
        $invite = Client::factory()->create(['status' => StatutClient::Invite]);
        $rdv = Appointment::factory()->for($invite)->a('2026-11-20 10:00')->create(self::ADRESSE + ['service_id' => $this->huile->id]);
        $this->actingAs($this->proprietaire, 'garage');

        $this->get(route('garage.rendez-vous.edit', $rdv))->assertSee('« Proposer au client » n\'est pas possible', false)->assertDontSee('value="proposer"', false);
        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['vehicule' => '', 'date' => '2026-11-21', 'heure' => '10:00', 'mode' => 'proposer']))
            ->assertSessionHasErrors('heure');
        $this->assertSame(0, AppointmentProposal::count());
    }

    /** P7 (mineur) : une autre date à venir se voit même si la date d'origine est passée, et compte dans le plafond. */
    public function test_p7_proposition_visible_apres_la_date_d_origine(): void
    {
        $rdv = $this->rdv('2026-11-17 10:00');
        $this->actingAs($this->proprietaire, 'garage')->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-20', 'heure' => '10:00', 'mode' => 'proposer']));
        $this->travelTo(Carbon::parse('2026-11-17 12:00'));

        $this->actingAs($this->client, 'client')->get(route('client.espace'))->assertSee('Le garage vous propose une autre date');
        $this->get(route('client.rendez-vous'))->assertSeeInOrder(['À venir', $rdv->ref]);
        $this->assertSame(1, $this->client->appointments()->aVenir()->count());
    }

    /** P8 (mineur) : un véhicule mis à la corbeille par le client reste celui du rendez-vous quand le garage enregistre. */
    public function test_p8_vehicule_a_la_corbeille_garde(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00');
        $this->vehicule->delete();
        $this->actingAs($this->proprietaire, 'garage');

        $this->get(route('garage.rendez-vous.edit', $rdv))->assertSee('retiré par le client')->assertSee('value="'.$this->vehicule->ref.'" x-model="vehicule" class="size-5 accent-marque" checked', false);
        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-20', 'heure' => '10:00', 'mode' => 'appliquer', 'notes_internes' => 'Note.']))->assertSessionHasNoErrors();
        $this->assertSame($this->vehicule->id, $rdv->fresh()->vehicle_id);
    }

    /** P9 (décision, prise par moi) : la zone change et le montant n'est pas touché → frais de la nouvelle zone. */
    public function test_p9_les_frais_suivent_la_zone_si_le_champ_n_est_pas_touche(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00');
        $laval = ['address_line' => '1, boulevard Saint-Martin Ouest', 'city' => 'Laval', 'postal_code' => 'H7N 1A1'];
        $this->actingAs($this->proprietaire, 'garage');

        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire($laval + ['date' => '2026-11-20', 'heure' => '10:00', 'mode' => 'appliquer', 'frais' => '0,00']))->assertSessionHasNoErrors();
        $this->assertSame([ZoneDeplacement::HorsIle, 6000], [$rdv->fresh()->travel_zone, $rdv->fresh()->travel_fee_cents]);

        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire($laval + ['date' => '2026-11-20', 'heure' => '10:00', 'mode' => 'appliquer', 'frais' => '35']))->assertSessionHasNoErrors();
        $this->assertSame(3500, $rdv->fresh()->travel_fee_cents);
    }

    /** P10 (décision, prise par moi) : une heure passée est permise au garage, pour consigner un travail, après alerte. */
    public function test_p10_une_heure_passee_demande_confirmation(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        $this->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => '2026-11-14', 'heure' => '10:00']))
            ->assertSessionHas('alertes', fn (array $a) => in_array('Cette heure est déjà passée : le rendez-vous servira à consigner un travail fait.', $a, true));
        $this->assertSame(0, Appointment::count());

        $this->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => '2026-11-14', 'heure' => '10:00', 'forcer' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(1, Appointment::count());
    }

    /** P11 (mineur) : terminer un rendez-vous plus ancien qu'un autre déjà terminé ne fait pas reculer le véhicule. */
    public function test_p11_un_ancien_releve_ne_fait_pas_reculer_le_vehicule(): void
    {
        $recent = $this->rdv('2026-11-16 08:00');
        $ancien = $this->rdv('2026-11-13 08:00');
        $this->actingAs($this->proprietaire, 'garage');

        $this->post(route('garage.rendez-vous.terminer', $recent), ['kilometrage' => '125000', 'vidange' => '1'])->assertSessionHasNoErrors();
        $this->post(route('garage.rendez-vous.terminer', $ancien), ['kilometrage' => '124000', 'vidange' => '1'])->assertSessionHasNoErrors(); // pas de « je confirme » demandé

        $this->vehicule->refresh();
        $this->assertSame([125000, '2026-11-16', 125000], [$this->vehicule->mileage, $this->vehicule->oil_last_change_date->toDateString(), $this->vehicule->oil_last_change_km]);
        $this->assertSame(124000, $ancien->fresh()->mileage_at_service);
    }

    /** P12 et P13 (mineurs) : après une erreur de « terminer », la case vidange reste décochée et l'erreur est annoncée. */
    public function test_p12_p13_erreur_de_terminer(): void
    {
        $rdv = $this->rdv('2026-11-16 08:00');

        $page = $this->actingAs($this->proprietaire, 'garage')->from(route('garage.rendez-vous.show', $rdv))->followingRedirects()
            ->post(route('garage.rendez-vous.terminer', $rdv), ['kilometrage' => '119000', 'vidange' => '0'])->assertOk()->getContent();

        $this->assertStringContainsString('Je confirme ce kilométrage', $page);
        $this->assertDoesNotMatchRegularExpression('#<input type="checkbox" name="vidange" value="1"[^>]*checked#', $page);
        $this->assertMatchesRegularExpression('#role="alert"[\s\S]*Rien n\'a été enregistré[\s\S]*moins que le dernier relevé#', $page);
    }

    /** P14 (mineur) : une retouche du garage ne change pas la raison affichée dans « À traiter ». */
    public function test_p14_la_raison_survit_a_une_retouche(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00', StatutRendezVous::EnAttente);
        $this->actingAs($this->client, 'client');
        TransitionRendezVous::modifierParClient($rdv, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-21 14:00'), null);

        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-21', 'heure' => '14:00', 'mode' => 'appliquer', 'notes_internes' => 'À rappeler.']));

        $this->get(route('garage.a-traiter'))->assertSee('Modifié par le client')->assertDontSee('Nouvelle réservation');
    }

    /** P15 (mineur) : un paramètre envoyé en tableau ne fait jamais d'erreur 500. */
    public function test_p15_parametres_en_tableau(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        $this->get(route('garage.rendez-vous', ['q' => ['x'], 'statut' => ['y'], 'periode' => ['z']]))->assertOk();
        $this->get(route('garage.rendez-vous.create', ['client' => ['x'], 'q' => ['y']]))->assertOk();
        $this->post(route('garage.rendez-vous.store'), ['client' => ['x']] + $this->formulaire(['client' => '']))->assertSessionHasErrors('client');
    }

    /** P17 (mineur) : verrou occupé → message, pas de page 500, quand le client répond à une proposition. */
    public function test_p17_verrou_occupe_quand_le_client_repond(): void
    {
        $rdv = $this->rdv('2026-11-20 10:00');
        $this->actingAs($this->proprietaire, 'garage')->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-19', 'heure' => '14:00', 'mode' => 'proposer']));

        config(['database.connections.autre' => config('database.connections.'.config('database.default'))]);
        $autre = DB::connection('autre');
        $verrou = 'garage-bosspam:creneaux:'.DB::connection()->getDatabaseName();
        config(['garage.verrou_secondes' => 1]); // l'attente réelle est de 10 s : inutile de la subir ici
        $this->assertSame(1, (int) $autre->selectOne('SELECT GET_LOCK(?, 0) AS o', [$verrou])->o);

        try {
            $this->actingAs($this->client, 'client')->post(route('client.rendez-vous.proposition.accepter', $rdv->ref))
                ->assertRedirect(route('client.rendez-vous.show', $rdv->ref))->assertSessionHas('erreur');
        } finally {
            $autre->selectOne('SELECT RELEASE_LOCK(?) AS o', [$verrou]);
        }

        $this->assertSame(StatutRendezVous::Proposition, $rdv->fresh()->status);
    }

    /** L3 : un geste du garage (refus, annulation, absent) ne compte pas comme activité du client (modélisation § 2.5). */
    public function test_l3_activite_du_client(): void
    {
        $this->client->forceFill(['last_activity_at' => '2026-01-01 00:00'])->saveQuietly();
        $rdv = $this->rdv('2026-11-20 10:00', StatutRendezVous::EnAttente);

        $this->actingAs($this->proprietaire, 'garage')->post(route('garage.rendez-vous.refuser', $rdv), ['motif_refus' => 'Complet.']);
        $this->assertSame('2026-01-01', $this->client->fresh()->last_activity_at->toDateString());

        $this->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => '2026-11-18', 'heure' => '10:00']));
        $this->assertSame('2026-11-16', $this->client->fresh()->last_activity_at->toDateString()); // créé = activité
    }

    /** L4 et L5 : le véhicule ajouté se lit au journal ; le garage retire sa proposition et garde la date d'origine. */
    public function test_l4_l5_vehicule_ajoute_et_retrait_de_proposition(): void
    {
        $this->actingAs($this->proprietaire, 'garage')
            ->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => '2026-11-18', 'heure' => '10:00', 'vehicule' => 'nouveau', 'nouveau_make' => 'Kia', 'nouveau_model' => 'Soul']));
        $rdv = Appointment::query()->sole();
        $this->assertSame(['vehicule' => ['ajoute']], $rdv->evenements()->sole()->changes);

        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['vehicule' => $rdv->vehicle->ref, 'date' => '2026-11-19', 'heure' => '14:00', 'mode' => 'proposer']));
        $this->assertSame(StatutRendezVous::Proposition, $rdv->fresh()->status);

        $this->post(route('garage.rendez-vous.retirer-proposition', $rdv))->assertRedirect(route('garage.rendez-vous.show', $rdv));
        $this->assertSame([StatutRendezVous::Confirme, '2026-11-18 10:00', 'retiree'], [$rdv->fresh()->status, $rdv->fresh()->starts_at->format('Y-m-d H:i'), AppointmentProposal::query()->sole()->status]);
        $this->assertTrue(CalculCreneaux::estLibre($this->huile, Carbon::parse('2026-11-19 14:00')));
    }

    // ------------------------------------------------------------------ outils

    private function rdv(string $debut, StatutRendezVous $statut = StatutRendezVous::Confirme, array $autres = []): Appointment
    {
        return Appointment::factory()->for($this->client)->a($debut)->create($autres + self::ADRESSE + [
            'service_id' => $this->huile->id, 'vehicle_id' => $this->vehicule->id, 'status' => $statut, 'price_cents' => 9000,
        ]);
    }

    /** @param  array<string, string|int>  $autres */
    private function formulaire(array $autres = []): array
    {
        return $autres + [
            'client' => $this->client->ref, 'service' => 'changement-d-huile', 'vehicule' => $this->vehicule->ref,
            'address_line' => '4521, rue Fabre', 'city' => 'Montréal', 'postal_code' => 'h2j3v6',
            'date' => '2026-11-18', 'heure' => '10:00', 'duree' => 60,
        ];
    }
}
