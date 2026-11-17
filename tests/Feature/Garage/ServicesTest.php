<?php

namespace Tests\Feature\Garage;

use App\Enums\ActionJournal;
use App\Enums\ModeConfirmation;
use App\Enums\Permission;
use App\Enums\TypePrix;
use App\Models\ActivityLog;
use App\Models\Service;
use App\Models\User;
use App\Support\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cahier M9 : services, prix, durées, confirmation, suspension, ordre, désactivation — droit « Services et prix ». */
class ServicesTest extends TestCase
{
    use RefreshDatabase;

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->proprietaire = User::factory()->proprietaire()->create();
    }

    private function donnees(array $autres = []): array
    {
        return $autres + [
            'name' => 'Remplacement de batterie',
            'description' => 'Test et pose d\'une batterie neuve.',
            'duration_minutes' => '45',
            'buffer_minutes' => '30',
            'price_type' => 'fixe',
            'prix' => '89,99',
            'show_price' => '1',
            'approval_mode' => 'auto',
            'suspended_until' => '',
            'suspension_message' => '',
        ];
    }

    public function test_les_cinq_services_de_depart_arrivent_sans_prix_affiche(): void
    {
        $services = Service::query()->ordonnes()->get();

        $this->assertSame(
            ['Mécanique automobile', 'Changement d\'huile', 'Changement de pneus', 'Changement de freins', 'Diagnostic'],
            $services->pluck('name')->all(),
        );
        $this->assertTrue($services->every(fn (Service $s) => ! $s->show_price && $s->prixPourClient() === null));
        $this->assertSame(ModeConfirmation::Manuelle, $services->last()->approval_mode); // Diagnostic, règle de juin
        $this->assertSame([1, 2, 3, 4, 5], $services->pluck('sort_order')->all());
    }

    public function test_le_proprietaire_cree_un_service_au_prix_saisi_en_dollars(): void
    {
        $this->actingAs($this->proprietaire, 'garage')
            ->post(route('garage.services.store'), $this->donnees())
            ->assertRedirect(route('garage.services'));

        $service = Service::query()->where('name', 'Remplacement de batterie')->sole();
        $this->assertSame(8999, $service->price_cents);
        $this->assertSame(45, $service->duration_minutes);
        $this->assertSame('remplacement-de-batterie', $service->slug);
        $this->assertSame(6, $service->sort_order);
        $this->assertSame("89,99\u{00A0}$", $service->prixPourClient());

        $journal = ActivityLog::query()->where('action', ActionJournal::ServiceCree)->sole();
        $this->assertTrue($journal->sujet->is($service));
    }

    /** Critère 13 (première moitié) : un employé « Services et prix » change le prix et la durée. */
    public function test_un_employe_services_change_le_prix_et_la_duree(): void
    {
        $employe = User::factory()->avecDroits([Permission::Services])->create();
        $huile = Service::query()->where('slug', 'changement-d-huile')->sole();

        $this->actingAs($employe, 'garage')
            ->put(route('garage.services.update', $huile), $this->donnees([
                'name' => 'Changement d\'huile',
                'description' => $huile->description,
                'duration_minutes' => '45',
                'price_type' => 'a_partir_de',
                'prix' => '95',
            ]))
            ->assertRedirect(route('garage.services'));

        $huile->refresh();
        $this->assertSame(9500, $huile->price_cents);
        $this->assertSame(45, $huile->duration_minutes);
        $this->assertSame(TypePrix::APartirDe, $huile->price_type);
        $this->assertSame("À partir de 95,00\u{00A0}$", $huile->prixPourClient());

        $journal = ActivityLog::query()->where('action', ActionJournal::ServiceModifie)->sole();
        $this->assertSame($employe->id, $journal->user_id);
        $this->assertSame("aucun → 95,00\u{00A0}$", $journal->details['valeurs']['prix']);
        $this->assertSame('1 h → 45 min', $journal->details['valeurs']['durée']);
        $this->assertArrayNotHasKey('description', $journal->details['valeurs']);

        // La page du journal le montre au propriétaire.
        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.journal', ['categorie' => 'services']))
            ->assertOk()->assertSee('a modifié le service')->assertSee('95,00', false);
    }

    public function test_avec_les_taxes_le_prix_est_dit_avant_taxes(): void
    {
        $service = Service::factory()->create(['price_type' => TypePrix::Fixe, 'price_cents' => 6000, 'show_price' => true]);
        app(Reglages::class)->enregistrer(['taxes.actives' => true]);

        $this->assertSame("60,00\u{00A0}$ avant taxes", $service->prixPourClient());
    }

    public function test_un_employe_sans_le_droit_ne_touche_a_aucun_service(): void
    {
        $employe = User::factory()->avecDroits([Permission::Clients, Permission::Parametres])->create();
        $service = Service::query()->first();
        $this->actingAs($employe, 'garage');

        $this->get(route('garage.services'))->assertForbidden();
        $this->get(route('garage.services.create'))->assertForbidden();
        $this->get(route('garage.services.edit', $service))->assertForbidden();
        $this->post(route('garage.services.store'), $this->donnees())->assertForbidden();
        $this->put(route('garage.services.update', $service), $this->donnees())->assertForbidden();
        $this->post(route('garage.services.deplacer', [$service, 'descendre']))->assertForbidden();
        $this->post(route('garage.services.desactiver', $service))->assertForbidden();

        $this->assertSame(5, Service::count());
        $this->assertTrue($service->fresh()->is_active);
    }

    public function test_les_erreurs_de_saisie(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        $this->post(route('garage.services.store'), $this->donnees(['prix' => '']))->assertSessionHasErrors('prix');
        $this->post(route('garage.services.store'), $this->donnees(['prix' => 'quatre-vingts']))->assertSessionHasErrors('prix');
        $this->post(route('garage.services.store'), $this->donnees(['prix' => '20000']))->assertSessionHasErrors('prix');
        $this->post(route('garage.services.store'), $this->donnees(['duration_minutes' => '50']))->assertSessionHasErrors('duration_minutes');
        $this->post(route('garage.services.store'), $this->donnees(['name' => 'Diagnostic']))->assertSessionHasErrors('name');
        $this->post(route('garage.services.store'), $this->donnees(['suspended_until' => today()->subDay()->toDateString()]))
            ->assertSessionHasErrors('suspended_until');

        $this->assertSame(5, Service::count());
    }

    public function test_sur_soumission_n_a_pas_de_montant(): void
    {
        $this->actingAs($this->proprietaire, 'garage')
            ->post(route('garage.services.store'), $this->donnees(['price_type' => 'sur_soumission', 'prix' => '50']))
            ->assertSessionHasNoErrors();

        $service = Service::query()->where('name', 'Remplacement de batterie')->sole();
        $this->assertNull($service->price_cents);
        $this->assertSame('Sur soumission', $service->prixPourClient());
        $this->assertNull($service->montantAffiche());
    }

    public function test_une_suspension_retire_le_service_jusqu_a_la_date_incluse(): void
    {
        $this->travelTo('2026-11-16 10:00');
        $pneus = Service::query()->where('slug', 'changement-de-pneus')->sole();

        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.services.update', $pneus), $this->donnees([
                'name' => $pneus->name, 'price_type' => 'sur_soumission', 'prix' => '',
                'suspended_until' => '2027-03-31', 'suspension_message' => 'Les pneus reprennent le 1er avril.',
            ]))->assertSessionHasNoErrors();

        $this->assertNotContains('changement-de-pneus', Service::query()->offerts()->pluck('slug'));
        $this->assertTrue($pneus->fresh()->estSuspendu(now()->setDate(2027, 3, 31)));
        $this->assertFalse($pneus->fresh()->estSuspendu(now()->setDate(2027, 4, 1)));

        $this->travelTo('2027-04-01 08:00');
        $this->assertContains('changement-de-pneus', Service::query()->offerts()->pluck('slug'));
    }

    public function test_sans_date_de_suspension_le_message_est_efface(): void
    {
        $service = Service::factory()->create(['suspended_until' => today()->addMonth(), 'suspension_message' => 'Plus tard.']);

        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.services.update', $service), $this->donnees(['name' => $service->name, 'suspension_message' => 'Plus tard.']))
            ->assertSessionHasNoErrors();

        $this->assertNull($service->fresh()->suspended_until);
        $this->assertNull($service->fresh()->suspension_message);
    }

    public function test_l_ordre_se_change_d_un_rang_a_la_fois(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        $diagnostic = Service::query()->where('slug', 'diagnostic')->sole();
        $mecanique = Service::query()->where('slug', 'mecanique-automobile')->sole();

        $this->post(route('garage.services.deplacer', [$diagnostic, 'monter']))
            ->assertRedirect(route('garage.services').'#service-diagnostic');
        $this->post(route('garage.services.deplacer', [$mecanique, 'monter'])); // déjà premier : rien ne bouge
        $this->post(route('garage.services.deplacer', [$diagnostic, 'descendre'])); // il redescend en 5e place

        $this->assertSame(
            ['mecanique-automobile', 'changement-d-huile', 'changement-de-pneus', 'changement-de-freins', 'diagnostic'],
            Service::query()->ordonnes()->pluck('slug')->all(),
        );

        $this->post(route('garage.services.deplacer', [$diagnostic, 'monter']));
        $this->post(route('garage.services.deplacer', [$diagnostic, 'monter']));
        $this->assertSame(
            ['mecanique-automobile', 'changement-d-huile', 'diagnostic', 'changement-de-pneus', 'changement-de-freins'],
            Service::query()->ordonnes()->pluck('slug')->all(),
        );
        $this->assertSame([1, 2, 3, 4, 5], Service::query()->ordonnes()->pluck('sort_order')->all());
    }

    public function test_desactiver_et_reactiver(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        $freins = Service::query()->where('slug', 'changement-de-freins')->sole();

        $this->post(route('garage.services.desactiver', $freins))->assertRedirect(route('garage.services'));
        $this->assertFalse($freins->fresh()->is_active);
        $this->assertNotContains('changement-de-freins', Service::query()->offerts()->pluck('slug'));

        $this->post(route('garage.services.reactiver', $freins));
        $this->assertTrue($freins->fresh()->is_active);
        $this->assertSame(
            [ActionJournal::ServiceDesactive, ActionJournal::ServiceReactive],
            ActivityLog::query()->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_les_adresses_n_exposent_aucun_identifiant_numerique(): void
    {
        $service = Service::factory()->create(['name' => 'Pneus !']);
        $double = Service::factory()->create(['name' => 'Pneus']);

        $this->assertSame('pneus', $service->slug);
        $this->assertSame('pneus-2', $double->slug);
        $this->assertStringEndsWith('/garage/services/pneus-2/modifier', route('garage.services.edit', $double));

        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.services'))
            ->assertOk()
            ->assertSee(route('garage.services.edit', $double), false)
            ->assertDontSee('/garage/services/'.$double->id.'/', false);
    }
}
