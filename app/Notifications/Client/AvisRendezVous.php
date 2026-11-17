<?php

namespace App\Notifications\Client;

use App\Models\Appointment;
use App\Notifications\AvisBase;
use App\Notifications\Gabarit as G;
use App\Support\Format;

/**
 * Avis au client sur son rendez-vous (modélisation § 7, n° 4 à 8, 10 à 13). Courriel et cloche.
 * Aucune note interne, jamais : seulement ce que le client voit déjà dans son espace.
 */
class AvisRendezVous extends AvisBase
{
    public function __construct(public readonly string $cas, public readonly Appointment $rdv) {}

    protected function contenu(object $notifiable): array
    {
        $rdv = $this->rdv;
        $quand = Format::date($rdv->starts_at).', '.Format::heureRonde($rdv->starts_at);
        $service = G::texte($rdv->service->name);
        $adresse = G::texte($rdv->address_line.', '.$rdv->city);
        $motif = $rdv->status_reason ? 'Mot du garage : « '.G::texte($rdv->status_reason).' »' : null;
        $telephone = G::texte(reglage('garage.telephone'));
        $proposition = $rdv->propositionEnAttente;
        $lien = route('client.rendez-vous.show', $rdv->ref);

        [$sujet, $titre, $lignes, $bouton] = match ($this->cas) {
            'en_attente' => ['Demande de rendez-vous reçue', 'Demande reçue, en attente',
                ["Nous avons bien reçu votre demande : **{$service}**, le **{$quand}**.", 'Le garage va la confirmer ; vous recevrez un courriel.'], 'Voir mon rendez-vous'],
            'confirme' => ['Rendez-vous confirmé', 'Rendez-vous confirmé',
                ["Votre rendez-vous est confirmé : **{$service}**, le **{$quand}**.", "Adresse : {$adresse}."], 'Voir mon rendez-vous'],
            'refuse' => ['Rendez-vous refusé', 'Rendez-vous refusé',
                array_values(array_filter(["Le garage ne peut pas faire le rendez-vous du **{$quand}** ({$service}).", $motif, "Pour en parler : {$telephone}."])), 'Voir mon rendez-vous'],
            'deplace' => ['Rendez-vous modifié', 'Rendez-vous modifié par le garage',
                ["Le garage a modifié votre rendez-vous : **{$service}**, le **{$quand}**, au {$adresse}.", "Une question ? {$telephone}."], 'Voir mon rendez-vous'],
            'deplace_confirme' => ['Rendez-vous confirmé, avec des changements', 'Rendez-vous confirmé et modifié par le garage',
                ["Votre rendez-vous est confirmé, avec des changements : **{$service}**, le **{$quand}**, au {$adresse}.", "Une question ? {$telephone}."], 'Voir mon rendez-vous'],
            'propose' => ['Le garage vous propose une autre date', 'Autre date proposée',
                array_values(array_filter([
                    "Pour votre rendez-vous du **{$quand}** ({$service}), le garage vous propose le **".($proposition ? Format::date($proposition->starts_at).', '.Format::heureRonde($proposition->starts_at) : '—').'**.',
                    $proposition?->message ? 'Message du garage : « '.G::texte($proposition->message).' »' : null,
                    'Acceptez-la ou gardez votre date dans votre espace client.',
                ])), 'Accepter ou garder ma date'],
            'proposition_retiree' => ['Votre rendez-vous ne change pas', 'Autre date retirée',
                ["Le garage a retiré l'autre date proposée : votre rendez-vous reste le **{$quand}** ({$service})."], 'Voir mon rendez-vous'],
            'modifie' => ['Modification reçue', 'Modification reçue, en attente',
                ["Votre modification est enregistrée : **{$service}**, le **{$quand}**.", 'Le garage va la confirmer ; vous recevrez un courriel.'], 'Voir mon rendez-vous'],
            'annule' => ['Rendez-vous annulé', 'Rendez-vous annulé par le garage',
                array_values(array_filter(["Le garage a annulé votre rendez-vous du **{$quand}** ({$service}).", $motif, "Pour en reprendre un : {$telephone}."])), 'Voir mon rendez-vous'],
            'rappel' => ['Rappel : votre rendez-vous de demain', 'Rendez-vous demain',
                ["Rappel : **{$service}**, demain, le **{$quand}**, au {$adresse}.", "Un empêchement ? Appelez le {$telephone}."], 'Voir mon rendez-vous'],
            'termine' => ['Intervention terminée', 'Intervention terminée',
                $this->resume($service), 'Voir mon véhicule'],
        };

        if ($this->cas === 'termine' && $rdv->vehicle && ! $rdv->vehicle->trashed()) {
            $lien = route('client.vehicules.show', $rdv->vehicle->ref);
        }

        return [
            'sujet' => $sujet,
            'salutation' => 'Bonjour '.G::texte($rdv->client?->first_name).',',
            'lignes' => $lignes,
            'bouton' => [$bouton, $lien],
            'titre' => $titre,
            'texte' => trim(strip_tags(str_replace(['**', '\\'], '', $lignes[0]))),
            'lien' => $lien,
            'cles' => ['rdv' => $rdv->ref, 'client_ref' => $rdv->client?->ref],
        ];
    }

    /** N° 13 : résumé et prochaine vidange estimée. @return list<string> */
    private function resume(string $service): array
    {
        $rdv = $this->rdv;
        $lignes = ["Merci ! **{$service}** est terminé ({$rdv->starts_at->locale('fr_CA')->isoFormat('D MMMM YYYY')})."];

        if ($rdv->mileage_at_service !== null) {
            $lignes[] = 'Kilométrage relevé : '.number_format($rdv->mileage_at_service, 0, ',', ' ').' km.';
        }

        if ($rdv->vehicle) {
            $prochaine = $rdv->vehicle->prochaineVidange();
            $morceaux = array_filter([
                $prochaine['km'] !== null ? 'vers '.number_format($prochaine['km'], 0, ',', ' ').' km' : null,
                $prochaine['date'] ? 'ou vers le '.Format::date($prochaine['date']) : null,
            ]);

            if ($morceaux !== []) {
                $lignes[] = 'Prochaine vidange estimée '.implode(' ', $morceaux).', selon le premier atteint.';
            }
        }

        return $lignes;
    }
}
