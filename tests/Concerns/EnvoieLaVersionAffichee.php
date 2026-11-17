<?php

namespace Tests\Concerns;

use App\Models\Appointment;
use App\Models\AppointmentProposal;

/**
 * Comme un navigateur : les formulaires du garage envoient la version du rendez-vous qu'ils affichent (`version`),
 * et ceux du client l'identifiant de la proposition affichée (`proposition`). Ici, la version ACTUELLE au moment de
 * l'envoi ; un test de version périmée passe la sienne explicitement (revue Pat, étape 4, P2 à P4).
 */
trait EnvoieLaVersionAffichee
{
    public function put($uri, array $data = [], array $headers = [])
    {
        if (preg_match('#/garage/rendez-vous/(RDV-[A-Z0-9]+)$#', $uri, $m) && ! array_key_exists('version', $data)) {
            $data['version'] = Appointment::query()->where('ref', $m[1])->first()?->empreinte();
        }

        return parent::put($uri, $data, $headers);
    }

    public function post($uri, array $data = [], array $headers = [])
    {
        if (preg_match('#/garage/rendez-vous/(RDV-[A-Z0-9]+)/accepter$#', $uri, $m) && ! array_key_exists('version', $data)) {
            $data['version'] = Appointment::query()->where('ref', $m[1])->first()?->empreinte();
        }

        if (preg_match('#/mon-espace/rendez-vous/(RDV-[A-Z0-9]+)/proposition/#', $uri, $m) && ! array_key_exists('proposition', $data)) {
            $rdv = Appointment::query()->where('ref', $m[1])->first();
            $data['proposition'] = $rdv ? (AppointmentProposal::query()->where('appointment_id', $rdv->id)->where('status', 'en_attente')->max('id') ?? 0) : 0;
        }

        return parent::post($uri, $data, $headers);
    }
}
