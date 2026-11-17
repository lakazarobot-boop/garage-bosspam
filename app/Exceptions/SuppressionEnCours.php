<?php

namespace App\Exceptions;

use App\Models\Client;
use App\Support\Format;

/**
 * Le client a demandé la suppression de son compte (Loi 25) : pas de nouveau rendez-vous tant que la demande tient.
 * Sinon, le rendez-vous à venir serait détruit avec le compte (revue Pat, étape 6, D9). Le client annule sa demande
 * depuis son profil s'il veut rester.
 */
class SuppressionEnCours extends TransitionInterdite
{
    public static function pourLeClient(): self
    {
        return new self('Vous avez demandé la suppression de votre compte : pour prendre un rendez-vous, annulez d\'abord cette demande (Profil).');
    }

    public static function pourLeGarage(Client $client): self
    {
        return new self('Ce client a demandé la suppression de son compte : il sera supprimé au plus tard le '
            .Format::date($client->deletion_requested_at->copy()->addDays((int) config('conservation.suppression_demandee_jours')))
            .'. Pas de nouveau rendez-vous, sauf s\'il annule sa demande depuis son espace.');
    }
}
