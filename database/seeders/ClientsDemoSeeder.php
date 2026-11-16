<?php

namespace Database\Seeders;

use App\Enums\ActionJournal;
use App\Enums\Role;
use App\Enums\StatutClient;
use App\Models\Client;
use App\Models\User;
use App\Support\Journal;
use Illuminate\Database\Seeder;

/**
 * LOCAL ET DÉMO SEULEMENT : clients FICTIFS (noms inventés, adresses @exemple.test, numéros 555-01xx
 * réservés à la fiction). Un client actif connu sert aux contrôles : client.demo@garagebosspam.test,
 * mot de passe CLIENT_DEMO_PASSWORD du .env.
 */
class ClientsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $proprietaire = User::where('role', Role::Proprietaire->value)->first();

        $clients = [
            // prénom, nom, courriel, téléphone, adresse, ville, code postal, état
            ['Démo', 'Client', 'client.demo@garagebosspam.test', '514-555-0110', '4521, rue Fabre', 'Montréal', 'H2J 3V6', 'actif'],
            ['Sophie', 'Lavoie', 'sophie.lavoie@exemple.test', '514-555-0111', '1820, avenue du Mont-Royal Est', 'Montréal', 'H2H 1J4', 'actif'],
            ['Karim', 'Benali', 'karim.benali@exemple.test', '438-555-0112', '7340, rue Saint-Hubert', 'Montréal', 'H2R 2N3', 'actif'],
            ['Marie-Ève', 'Tremblay', 'me.tremblay@exemple.test', '514-555-0113', '255, boulevard Cartier Ouest', 'Laval', 'H7N 2J3', 'invite'],
            ['Jean-François', 'Roy', 'jf.roy@exemple.test', '450-555-0114', '18, rue des Érables', 'Longueuil', 'J4H 1A1', 'invite_ancien'],
            ['Aïssatou', 'Diallo', 'aissatou.diallo@exemple.test', '514-555-0115', '3605, rue Ontario Est', 'Montréal', 'H1W 1R9', 'invite'],
            ['Luc', 'Gagnon', 'luc.gagnon@exemple.test', null, null, null, null, 'invite'],
            ['Nathalie', 'Côté', 'nathalie.cote@exemple.test', '514-555-0117', '960, rue Notre-Dame Ouest', 'Montréal', 'H3C 1J9', 'desactive'],
        ];

        foreach ($clients as [$prenom, $nom, $courriel, $telephone, $adresse, $ville, $codePostal, $etat]) {
            $client = Client::withTrashed()->firstOrNew(['email' => $courriel]);
            $client->fill([
                'first_name' => $prenom, 'last_name' => $nom, 'phone' => $telephone,
                'address_line' => $adresse, 'city' => $ville, 'postal_code' => $codePostal,
                'contact_preference' => 'courriel', 'source' => 'garage',
                'created_by_user_id' => $proprietaire?->id,
            ]);
            $client->forceFill(['last_activity_at' => now(), 'deleted_at' => null])->save();

            if ($etat === 'actif' || $etat === 'desactive') {
                $client->forceFill([
                    'status' => $etat === 'actif' ? StatutClient::Actif : StatutClient::Desactive,
                    'password' => $courriel === 'client.demo@garagebosspam.test' ? env('CLIENT_DEMO_PASSWORD', str()->random(32)) : str()->random(32),
                    'activated_at' => now()->subWeeks(3),
                    'privacy_consent_at' => now()->subWeeks(3),
                    'privacy_policy_version' => config('garage.politique_version'),
                    'access_code_hash' => null,
                    'access_code_encrypted' => null,
                ])->save();
            } else {
                $client->forceFill(['status' => StatutClient::Invite])->save();
                if (! $client->aUnCodeAcces()) {
                    $client->attribuerCodeAcces();
                }
                if ($etat === 'invite_ancien') {
                    $client->forceFill(['access_code_generated_at' => now()->subDays(41)])->save();
                }
            }

            if ($client->wasRecentlyCreated && $proprietaire) {
                Journal::consigner($proprietaire, ActionJournal::ClientCree, $client);
            }
        }

        $this->command?->info(count($clients).' clients fictifs prêts (dont client.demo@garagebosspam.test, mot de passe : CLIENT_DEMO_PASSWORD du .env).');
    }
}
