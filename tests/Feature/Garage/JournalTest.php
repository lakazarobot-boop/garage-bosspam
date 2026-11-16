<?php

namespace Tests\Feature\Garage;

use App\Enums\ActionJournal;
use App\Enums\Permission;
use App\Models\Client;
use App\Models\User;
use App\Support\Journal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cahier M11 : journal d'activité, réservé au propriétaire. */
class JournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_proprietaire_lit_qui_a_fait_quoi(): void
    {
        $proprietaire = User::factory()->proprietaire()->create();
        $employe = User::factory()->avecDroits([Permission::Clients])->create(['name' => 'Karim Diallo']);
        $client = Client::factory()->create(['first_name' => 'Julie', 'last_name' => 'Gagnon']);
        Journal::consigner($employe, ActionJournal::ClientCree, $client);

        $this->actingAs($proprietaire, 'garage')
            ->get(route('garage.journal'))
            ->assertOk()
            ->assertSeeInOrder(['Karim Diallo', 'a créé la fiche du client', 'Julie Gagnon']);

        $this->get(route('garage.journal', ['categorie' => 'equipe']))->assertDontSee('Julie Gagnon');
        $this->get(route('garage.journal', ['personne' => $employe->ref]))->assertSee('Julie Gagnon');
        $this->get(route('garage.journal', ['personne' => $proprietaire->ref]))->assertDontSee('Julie Gagnon');
    }

    public function test_le_sujet_est_garde_par_alias_jamais_par_nom_de_classe(): void
    {
        $client = Client::factory()->create();
        $entree = Journal::consigner(null, ActionJournal::ClientActive, $client);

        $this->assertSame('client', $entree->subject_type);
        $this->assertSame($client->ref, $entree->details['ref']);
    }

    public function test_un_employe_ne_lit_pas_le_journal(): void
    {
        $this->actingAs(User::factory()->avecDroits(Permission::cases())->create(), 'garage')
            ->get(route('garage.journal'))
            ->assertForbidden();
    }

    public function test_la_fiche_client_montre_son_historique(): void
    {
        $proprietaire = User::factory()->proprietaire()->create(['name' => 'Patrick Boss']);
        $client = Client::factory()->create();
        Journal::consigner($proprietaire, ActionJournal::ClientCodeRegenere, $client);

        $this->actingAs($proprietaire, 'garage')
            ->get(route('garage.clients.show', $client))
            ->assertSeeInOrder(['Historique de la fiche', 'Patrick Boss', 'a régénéré le code d&#039;activation du client'], false);
    }
}
