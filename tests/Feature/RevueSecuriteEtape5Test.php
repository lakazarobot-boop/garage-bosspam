<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\StatutRendezVous;
use App\Enums\TypePrix;
use App\Models\Appointment;
use App\Models\BlockedPeriod;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\EnvoieLaVersionAffichee;
use Tests\TestCase;

/**
 * Non-régression de la relecture de Pat sur l'étape 5 (commit 8950010), côté serveur. Le JavaScript (messages,
 * grille élargie, déplacement sans glisser, sélection de plusieurs jours, réponses tardives) est vérifié dans le
 * navigateur par tests/a11y/parcours-etape5.mjs. Lundi 16 novembre 2026, 9 h.
 */
class RevueSecuriteEtape5Test extends TestCase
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
        $this->vehicule = Vehicle::factory()->for($this->client)->create();
        $this->huile = Service::query()->where('slug', 'changement-d-huile')->sole();
        $this->huile->forceFill(['price_type' => TypePrix::Fixe, 'price_cents' => 9000, 'duration_minutes' => 60, 'buffer_minutes' => 30])->save();
    }

    /** D1 (tranché par moi) : le droit « Calendrier » seul déplace un rendez-vous confirmé, en appliquant ; rien d'autre. */
    public function test_d1_le_droit_calendrier_seul_n_accepte_ni_ne_propose(): void
    {
        $attente = $this->rdv('2026-11-18 10:00', StatutRendezVous::EnAttente);
        $confirme = $this->rdv('2026-11-20 10:00');
        $this->actingAs(User::factory()->avecDroits([Permission::Calendrier])->create(), 'garage');

        $flux = collect($this->getJson($this->flux('2026-11-15', '2026-11-22'))->json())->keyBy('id');
        $this->assertSame([false, true], [$flux[$attente->ref]['editable'], $flux[$confirme->ref]['editable']]);
        $this->assertFalse($flux[$confirme->ref]['extendedProps']['peutProposer']);

        $this->deplacer($attente, '2026-11-19 10:00')->assertForbidden()->assertJsonPath('statut', 'erreur');
        $this->deplacer($confirme, '2026-11-21 10:00', 'proposer')->assertForbidden();
        $this->assertSame([StatutRendezVous::EnAttente, StatutRendezVous::Confirme], [$attente->fresh()->status, $confirme->fresh()->status]);

        $this->deplacer($confirme, '2026-11-19 14:00')->assertOk();
        $this->assertSame('2026-11-19 14:00', $confirme->fresh()->starts_at->format('Y-m-d H:i'));
    }

    /** D2 : le flux lit la date des bornes, quel que soit le fuseau du navigateur. */
    public function test_d2_le_flux_ne_perd_aucun_jour_selon_le_fuseau(): void
    {
        $samedi = $this->rdv('2026-11-21 10:00');
        $this->actingAs($this->proprietaire, 'garage');

        foreach (['-05:00', '-04:00', '+01:00', 'Z'] as $decalage) {
            $ids = collect($this->getJson($this->flux('2026-11-15T00:00:00'.$decalage, '2026-11-22T00:00:00'.$decalage))->assertOk()->json())->pluck('id');
            $this->assertContains($samedi->ref, $ids, 'décalage '.$decalage);
        }
    }

    /** D3 et D10 : une date qui n'existe pas, ou passée pour un blocage, est ignorée (jamais de page 500). */
    public function test_d3_d10_dates_impossibles_ignorees(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        foreach (['2026-13-01', '2026-12-99', '2027-02-31'] as $date) {
            $this->get(route('garage.rendez-vous.create', ['date' => $date, 'heure' => '10:00']))->assertOk()->assertDontSee('value="'.$date.'"', false);
            $this->get(route('garage.fermetures', ['type' => 'jours', 'date' => $date]))->assertOk()->assertDontSee('value="'.$date.'"', false);
        }

        $this->get(route('garage.fermetures', ['type' => 'plage', 'date' => '2026-11-10', 'debut' => '10:00', 'fin' => '10:30']))->assertOk()
            ->assertDontSee('value="2026-11-10"', false)->assertSee('value="2026-11-16"', false);
        $this->get(route('garage.calendrier', ['jour' => '2027-02-31']))->assertOk();
        $this->assertNull($this->get(route('garage.calendrier', ['jour' => '2027-02-31']))->viewData('config')['jour']);

        // Plusieurs jours, depuis le calendrier : du premier au dernier.
        $page = $this->get(route('garage.fermetures', ['type' => 'jours', 'date' => '2026-11-18', 'au' => '2026-11-20']))->getContent();
        $this->assertMatchesRegularExpression('/id="champ-date_fin"[^>]*value="2026-11-20"/', $page);
    }

    /** D4 : « Cette semaine » ne cache rien — rendez-vous un jour fermé, journée entière bloquée, date proposée. */
    public function test_d4_cette_semaine_exacte(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        $lundi = $this->rdv('2026-11-20 10:00');
        $this->deplacer($lundi, '2026-11-16 14:00', 'appliquer', true)->assertOk(); // lundi, fermé (D29)
        BlockedPeriod::query()->create(['starts_at' => '2026-11-18 00:00', 'ends_at' => '2026-11-19 00:00', 'reason' => 'Congé']);
        BlockedPeriod::query()->create(['starts_at' => '2026-11-21 13:00', 'ends_at' => '2026-11-21 15:00', 'reason' => 'Pièces']);
        $autre = $this->rdv('2026-11-21 10:00');
        $this->deplacer($autre, '2026-11-19 10:00', 'proposer')->assertOk();

        $semaine = $this->get(route('garage.tableau-de-bord'))->assertOk()
            ->assertSeeInOrder(['Lun. 16', 'fermé', '1 rendez-vous', 'Mar. 17', 'libre', 'Mer. 18', 'bloqué', 'Jeu. 19', 'libre', '1 date proposée', 'Ven. 20', 'Sam. 21', 'bloqué en partie', '1 rendez-vous'])
            ->viewData('semaine');
        $this->assertSame(['entier', 'partiel'], [$semaine[2]['bloque'], $semaine[5]['bloque']]);
    }

    /** D6 et lien : ni véhicule ni ville dans le flux ; aucune clé `url` sans le droit d'ouvrir la fiche. */
    public function test_d6_flux_minimal(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00');
        $this->actingAs(User::factory()->avecDroits([Permission::Calendrier])->create(), 'garage');

        $evenement = collect($this->getJson($this->flux('2026-11-15', '2026-11-22'))->json())->firstWhere('id', $rdv->ref);
        $this->assertArrayNotHasKey('vehicule', $evenement['extendedProps']);
        $this->assertArrayNotHasKey('ville', $evenement['extendedProps']);
        $this->assertArrayNotHasKey('url', $evenement);
        $this->assertSame('2026-11-18 10:00', $evenement['extendedProps']['debut']);
    }

    /** D8 : la page dit à chacun le chemin sans glisser qui lui est ouvert. */
    public function test_d8_chemin_sans_glisser_selon_le_droit(): void
    {
        $this->actingAs(User::factory()->avecDroits([Permission::Calendrier])->create(), 'garage')
            ->get(route('garage.calendrier'))->assertSee('choisissez le rendez-vous, puis', false)->assertDontSee('« Modifier ou déplacer »', false);
        $this->actingAs($this->proprietaire, 'garage')
            ->get(route('garage.calendrier'))->assertSee('ouvrez le rendez-vous, puis « Modifier ou déplacer »', false);
    }

    /** D11 : sans session, le flux répond 401 en JSON ; et la connexion ne ramène jamais sur un flux. */
    public function test_d11_la_connexion_ne_ramene_pas_sur_le_flux(): void
    {
        $this->getJson($this->flux('2026-11-15', '2026-11-22'))->assertUnauthorized();

        $this->get($this->flux('2026-11-15', '2026-11-22'))->assertRedirect(route('garage.connexion'));
        $this->post(route('garage.connexion.store'), ['email' => $this->proprietaire->email, 'password' => 'password'])
            ->assertRedirect(route('garage.tableau-de-bord'));
    }

    // ------------------------------------------------------------------ outils

    private function flux(string $debut, string $fin): string
    {
        return route('garage.calendrier.evenements', ['start' => $debut, 'end' => $fin]);
    }

    private function deplacer(Appointment $rdv, string $debut, string $mode = 'appliquer', bool $forcer = false)
    {
        return $this->postJson(route('garage.calendrier.deplacer', $rdv), ['debut' => $debut, 'mode' => $mode, 'version' => $rdv->fresh()->empreinte(), 'forcer' => $forcer]);
    }

    private function rdv(string $debut, StatutRendezVous $statut = StatutRendezVous::Confirme): Appointment
    {
        return Appointment::factory()->for($this->client)->a($debut)->create(self::ADRESSE + [
            'service_id' => $this->huile->id, 'vehicle_id' => $this->vehicule->id, 'status' => $statut, 'price_cents' => 9000,
        ]);
    }
}
