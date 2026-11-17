<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\Vehicle;
use App\Support\PiecesJointes;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sert une photo au client, seulement si elle est jointe à SON véhicule ou à SON rendez-vous (404 sinon). */
class PhotoController extends Controller
{
    public function __invoke(Request $request, string $photo): StreamedResponse
    {
        $piece = Attachment::query()->where('ref', $photo)->firstOrFail();
        $sujet = $piece->attachable;
        $client = $request->user('client');

        abort_unless(
            ($sujet instanceof Vehicle || $sujet instanceof Appointment) && (int) $sujet->client_id === (int) $client->id,
            404,
        );

        return PiecesJointes::reponse($piece);
    }
}
