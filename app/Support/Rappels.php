<?php

namespace App\Support;

use App\Enums\EtatVidange;
use App\Enums\StatutClient;
use App\Enums\StatutRendezVous;
use App\Models\Appointment;
use App\Models\Vehicle;
use App\Notifications\Client\VidangeBientotDue;
use Illuminate\Support\Facades\DB;

/**
 * Rappels planifiés (modélisation § 7, n° 12 et 14). Chaque envoi est marqué AVANT de partir (une seule fois, même si
 * la tâche repasse). Le rappel de la veille accompagne tout rendez-vous confirmé encore prévu, même si le client a
 * demandé la suppression de son compte (le rendez-vous a lieu avant ; revue Pat, étape 6, D9) ; le rappel de
 * vidange, message commercial, ne part plus dès la demande.
 */
final class Rappels
{
    /** Rappel la veille : rendez-vous CONFIRMÉS de demain, une fois l'heure réglée passée. */
    public static function veille(): int
    {
        [$h, $m] = array_map('intval', explode(':', (string) reglage('rappels.heure_veille')) + [1 => 0]);

        if (now()->lt(today()->setTime($h, $m))) {
            return 0;
        }

        $nombre = 0;
        $ids = Appointment::query()->where('status', StatutRendezVous::Confirme->value)->whereNull('reminder_sent_at')
            ->whereBetween('starts_at', [today()->addDay(), today()->addDays(2)->subSecond()])
            ->pluck('id');

        foreach ($ids as $id) {
            $rdv = DB::transaction(function () use ($id) {
                $rdv = Appointment::query()->lockForUpdate()->find($id);

                if (! $rdv || $rdv->reminder_sent_at || $rdv->status !== StatutRendezVous::Confirme) {
                    return null;
                }

                $rdv->forceFill(['reminder_sent_at' => now()])->save();

                return $rdv;
            });

            if ($rdv) {
                Avis::rendezVous('rappel', $rdv);
                $nombre++;
            }
        }

        return $nombre;
    }

    /**
     * Rappel de vidange : consenti, bientôt due ou requise, une fois par cycle (remis à zéro à la vidange suivante).
     * Message commercial (LCAP) : sans adresse postale du garage dans les réglages, rien ne part (revue Pat, D11).
     */
    public static function vidange(): int
    {
        if (! self::vidangePeutPartir()) {
            return 0;
        }

        $nombre = 0;
        $vehicules = Vehicle::query()->where('oil_reminders_enabled', true)->whereNotNull('oil_reminders_consented_at')
            ->whereNull('oil_reminders_withdrawn_at')->whereNull('oil_reminder_sent_at')
            ->whereHas('client', fn ($q) => $q->whereNull('deletion_requested_at')->where('status', '!=', StatutClient::Desactive->value))
            ->with('client')->get();

        foreach ($vehicules as $vehicule) {
            if (! in_array($vehicule->etatVidange(), [EtatVidange::BientotDu, EtatVidange::Requis], true)) {
                continue;
            }

            $vehicule->forceFill(['oil_reminder_sent_at' => now()])->saveQuietly();
            Avis::auClient($vehicule->client, new VidangeBientotDue($vehicule));
            $nombre++;
        }

        return $nombre;
    }

    /** LCAP : l'adresse postale de l'expéditeur est réglée (Paramètres → Le garage). */
    public static function vidangePeutPartir(): bool
    {
        return filled(reglage('garage.adresse_postale'));
    }
}
