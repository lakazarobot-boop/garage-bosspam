<?php

namespace App\Http\Controllers\Garage;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\ServiceRequest;
use App\Models\Vehicle;
use App\Support\PiecesJointes;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sert une photo au personnel : véhicule ou rendez-vous → droit « Clients » ou « Demandes et rendez-vous » ;
 * demande d'un visiteur → « Demandes et rendez-vous ». Sinon 403.
 */
class PhotoController extends Controller
{
    public function __invoke(Request $request, string $photo): StreamedResponse
    {
        $piece = Attachment::query()->where('ref', $photo)->firstOrFail();
        $sujet = $piece->attachable()->withoutGlobalScopes()->first();
        $personne = $request->user('garage');

        $permis = match (true) {
            $sujet instanceof Vehicle, $sujet instanceof Appointment => $personne->can('clients') || $personne->can('rendez_vous'),
            $sujet instanceof ServiceRequest => $personne->can('rendez_vous'),
            default => false,
        };

        abort_unless($permis, 403);

        return PiecesJointes::reponse($piece);
    }
}
