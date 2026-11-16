<?php

namespace Tests\Feature\Garage;

use App\Enums\Permission;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Accueil du tableau de bord : carte « Codes non utilisés » (modélisation § 4.4). */
class TableauDeBordTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_codes_non_utilises_et_ceux_a_relancer(): void
    {
        $ancien = Client::factory()->create(['first_name' => 'Jean-François', 'last_name' => 'Roy']);
        $ancien->attribuerCodeAcces();
        $ancien->forceFill(['access_code_generated_at' => now()->subDays(41)])->save();
        Client::factory()->create()->attribuerCodeAcces();
        Client::factory()->actif()->create();

        $page = $this->actingAs(User::factory()->proprietaire()->create(), 'garage')->get(route('garage.tableau-de-bord'));

        $page->assertOk()
            ->assertSee('Codes non utilisés')
            ->assertSee('Jean-François Roy')
            ->assertSee('1 depuis plus de 30 jours', false)
            ->assertDontSee('@if', false)
            ->assertDontSee('@endif', false);
    }

    public function test_la_carte_est_absente_sans_le_droit_clients(): void
    {
        $this->actingAs(User::factory()->avecDroits([Permission::Calendrier])->create(), 'garage')
            ->get(route('garage.tableau-de-bord'))
            ->assertOk()
            ->assertDontSee('Codes non utilisés');
    }
}
