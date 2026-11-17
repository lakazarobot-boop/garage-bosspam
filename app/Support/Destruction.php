<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\ServiceRequest;
use App\Models\Vehicle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Destruction RÉELLE des renseignements personnels (cahier § 7.1 : on détruit plutôt qu'anonymiser ; modélisation
 * § 2.5). Avant de détruire un rendez-vous, il est compté dans `monthly_stats` (seuls des nombres restent). Les
 * fichiers sont effacés du disque APRÈS la transaction (rien n'est perdu si elle échoue). Sert à la suppression
 * demandée (Loi 25), à celle du propriétaire et aux destructions automatiques.
 */
final class Destruction
{
    /**
     * Le client et tout ce qui le concerne : véhicules, rendez-vous (journal, propositions), photos, demandes qu'il a
     * envoyées, avis de la cloche (les siens, et ceux du personnel qui le nomment).
     *
     * @return array<string, int> nombres détruits
     */
    public static function client(Client $client): array
    {
        $chemins = [];

        $nombres = DB::transaction(function () use ($client, &$chemins) {
            $client = Client::withTrashed()->lockForUpdate()->findOrFail($client->getKey());
            $rendezVous = Appointment::withTrashed()->where('client_id', $client->id)->with('service:id,name')->get();
            $vehicules = Vehicle::withTrashed()->where('client_id', $client->id)->pluck('id');
            $demandes = ServiceRequest::query()->where('client_id', $client->id)->pluck('id');
            $refsDemandes = ServiceRequest::query()->whereIn('id', $demandes)->pluck('ref');

            self::compter($rendezVous);

            $photos = Attachment::withTrashed()->where(fn ($q) => $q
                ->where(fn ($v) => $v->where('attachable_type', 'vehicule')->whereIn('attachable_id', $vehicules))
                ->orWhere(fn ($r) => $r->where('attachable_type', 'rendez_vous')->whereIn('attachable_id', $rendezVous->pluck('id')))
                ->orWhere(fn ($d) => $d->where('attachable_type', 'demande')->whereIn('attachable_id', $demandes)))->get();
            $chemins = $photos->pluck('path')->filter()->all();
            Attachment::withTrashed()->whereIn('id', $photos->pluck('id'))->forceDelete();

            ServiceRequest::query()->whereIn('id', $demandes)->delete();
            DB::table('notifications')->where('notifiable_type', 'client')->where('notifiable_id', $client->id)->delete();
            DB::table('notifications')->where('data', 'like', '%"client_ref":"'.$client->ref.'"%')->delete();
            foreach ($refsDemandes as $ref) {
                DB::table('notifications')->where('data', 'like', '%"demande":"'.$ref.'"%')->delete();
            }

            // La clé de cette table est le COURRIEL : un jeton jamais utilisé le gardait pour toujours (revue Pat, étape 6, D4).
            DB::table(config('auth.passwords.clients.table'))->where('email', $client->email)->delete();

            $client->forceDelete(); // véhicules, rendez-vous, journal et propositions suivent (clés étrangères en cascade)

            return ['clients' => 1, 'vehicules' => $vehicules->count(), 'rendez_vous' => $rendezVous->count(), 'photos' => $photos->count(), 'demandes' => $demandes->count()];
        });

        self::effacer($chemins);

        return $nombres;
    }

    /** Une demande de visiteur et ses photos. */
    public static function demande(ServiceRequest $demande): void
    {
        $chemins = [];

        DB::transaction(function () use ($demande, &$chemins) {
            $photos = Attachment::withTrashed()->where('attachable_type', 'demande')->where('attachable_id', $demande->id)->get();
            $chemins = $photos->pluck('path')->filter()->all();
            Attachment::withTrashed()->whereIn('id', $photos->pluck('id'))->forceDelete();
            DB::table('notifications')->where('data', 'like', '%"demande":"'.$demande->ref.'"%')->delete();
            $demande->delete();
        });

        self::effacer($chemins);
    }

    /** Des pièces jointes (photos), fichier compris. */
    public static function photos(Collection $photos): int
    {
        $chemins = $photos->pluck('path')->filter()->all();
        Attachment::withTrashed()->whereIn('id', $photos->pluck('id'))->forceDelete();
        self::effacer($chemins);

        return $photos->count();
    }

    /** Un véhicule (sorti de la corbeille du client) et ses photos ; ses rendez-vous passés le perdent (nullOnDelete). */
    public static function vehicule(Vehicle $vehicule): void
    {
        $photos = Attachment::withTrashed()->where('attachable_type', 'vehicule')->where('attachable_id', $vehicule->id)->get();
        DB::transaction(fn () => $vehicule->forceDelete());
        self::photos($photos);
    }

    /**
     * Compteurs gardés après destruction : nombre de rendez-vous par mois, service (son nom) et statut final.
     *
     * @param  Collection<int, Appointment>  $rendezVous
     */
    public static function compter(Collection $rendezVous): void
    {
        $groupes = $rendezVous->groupBy(fn (Appointment $r) => $r->starts_at->format('Y-m-01').'|'.($r->service?->name ?? 'Service supprimé').'|'.$r->status->value);

        foreach ($groupes as $cle => $liste) {
            [$mois, $service, $statut] = explode('|', $cle);
            DB::statement('INSERT INTO monthly_stats (month, service_name, status, count) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE count = count + VALUES(count)',
                [$mois, mb_substr($service, 0, 120), $statut, $liste->count()]);
        }
    }

    /** @param  list<string>  $chemins */
    private static function effacer(array $chemins): void
    {
        if ($chemins !== []) {
            Storage::disk('local')->delete($chemins);
        }
    }
}
