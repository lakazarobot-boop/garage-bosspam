<?php

namespace Tests\Feature;

use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientReferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_client_recoit_une_reference_publique_et_l_utilise_comme_cle_de_route(): void
    {
        $client = Client::factory()->create();

        $this->assertMatchesRegularExpression('/^CL-[0-9A-HJKMNP-TV-Z]{6}$/', $client->ref);
        $this->assertSame($client->ref, $client->getRouteKey());
    }

    public function test_les_secrets_du_client_ne_sortent_jamais_en_json(): void
    {
        $client = Client::factory()->actif()->create(['internal_notes' => 'Note interne du garage']);

        $json = $client->toArray();

        foreach (['password', 'access_code_hash', 'access_code_encrypted', 'internal_notes', 'remember_token'] as $champ) {
            $this->assertArrayNotHasKey($champ, $json);
        }
    }
}
