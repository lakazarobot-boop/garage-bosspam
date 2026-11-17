@php
    use App\Enums\StatutRendezVous;
    $legende = [
        ['rdv-confirme', 'circle-check', 'Confirmé'],
        ['rdv-en_attente', 'hourglass', 'En attente'],
        ['rdv-proposition', 'calendar-range', 'Autre date proposée'],
        ['rdv-proposee', 'calendar-range', 'Date proposée (en attente du client)'],
        ['rdv-termine', 'check', 'Terminé'],
        ['rdv-absent', 'user-x', 'Absent'],
    ];
@endphp
<x-layouts.garage titre="Calendrier">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <h1 class="text-3xl font-extrabold">Calendrier</h1>
            <p class="text-texte-2">Glissez un rendez-vous pour le déplacer (au téléphone : appui long, puis glisser). Touchez un moment libre pour prendre un rendez-vous ou le bloquer.</p>
        </div>
        @can('fermetures')
            <x-bouton variante="secondaire" href="{{ route('garage.fermetures') }}" class="px-4"><x-icone nom="calendar-x" /> Périodes bloquées</x-bouton>
        @endcan
    </div>

    <ul class="flex flex-wrap gap-2" aria-label="Légende du calendrier">
        @foreach ($legende as [$classe, $icone, $libelle])
            <li class="legende-calendrier {{ $classe }} inline-flex items-center gap-1.5 rounded-lg px-3 py-1 text-sm font-semibold"><x-icone :nom="$icone" class="size-4" /> {{ $libelle }}</li>
        @endforeach
        <li class="legende-calendrier legende-bloquee inline-flex items-center gap-1.5 rounded-lg px-3 py-1 text-sm font-semibold"><x-icone nom="ban" class="size-4" /> Période bloquée</li>
        <li class="legende-calendrier legende-fermee inline-flex items-center gap-1.5 rounded-lg px-3 py-1 text-sm font-semibold"><x-icone nom="lock" class="size-4" /> Hors des heures d'ouverture</li>
    </ul>

    <div x-data="calendrierGarage(@js($config))" class="space-y-4">
        <p role="status" aria-live="polite" x-bind:class="annonce ? 'flex items-start gap-2 rounded-xl bg-succes-fond px-4 py-3 font-semibold text-confirme' : 'sr-only'">
            <x-icone nom="circle-check" class="mt-0.5 shrink-0" x-show="annonce" /> <span x-text="annonce"></span>
        </p>
        {{-- Un échec de chargement n'est pas un succès : sa propre zone, en rouge (revue Pat, J2) --}}
        <p role="alert" x-show="erreurFlux" x-cloak class="flex items-start gap-2 rounded-xl bg-erreur-fond px-4 py-3 font-semibold text-refuse">
            <x-icone nom="circle-alert" class="mt-0.5 shrink-0" /> <span x-text="erreurFlux"></span>
        </p>

        <div x-ref="calendrier" class="calendrier-garage rounded-2xl border border-separateur bg-carte p-3 shadow-douce sm:p-4"></div>
        <noscript><p class="rounded-xl bg-section px-4 py-3">Le calendrier demande JavaScript. La <a href="{{ route('garage.rendez-vous') }}" class="font-semibold text-marque underline">liste des rendez-vous</a> reste disponible.</p></noscript>
        @can('rendez_vous')
            <p class="text-texte-2">Sans glisser-déposer (au clavier, par exemple) : ouvrez le rendez-vous, puis « Modifier ou déplacer ».</p>
        @else
            <p class="text-texte-2">Sans glisser-déposer (au clavier, par exemple) : choisissez le rendez-vous, puis «&nbsp;Déplacer…&nbsp;». Avec votre droit «&nbsp;Calendrier&nbsp;», seuls les rendez-vous confirmés se déplacent.</p>
        @endcan

        {{-- Déplacer : le même choix que sur la fiche (D14) --}}
        <dialog x-ref="dialogueDeplacer" aria-labelledby="titre-deplacer" class="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-2xl bg-carte p-0 text-texte shadow-douce backdrop:bg-sombre/50"
                x-on:cancel.prevent="fermerDeplacement()">
            <form x-on:submit.prevent="envoyerDeplacement()" class="space-y-4 p-6" x-show="deplacement">
                <h2 id="titre-deplacer" class="text-xl font-bold">Déplacer le rendez-vous</h2>
                <p><span class="font-semibold" x-text="deplacement?.client"></span> · <span x-text="deplacement?.service"></span></p>
                <p class="text-texte-2">De <span class="font-semibold text-texte" x-text="deplacement?.avant"></span><br>à <span class="font-semibold text-texte" x-text="deplacement?.apres"></span></p>

                <fieldset class="space-y-2">
                    <legend class="font-semibold">Comment ?</legend>
                    <label class="flex min-h-11 items-start gap-3">
                        <input type="radio" name="mode" value="appliquer" x-model="deplacement.mode" class="mt-1 size-5 accent-marque">
                        <span><span class="font-semibold">Appliquer et avertir</span><span class="block text-texte-2">Le rendez-vous est déplacé et confirmé.</span></span>
                    </label>
                    <template x-if="deplacement?.peutProposer">
                        <label class="flex min-h-11 items-start gap-3">
                            <input type="radio" name="mode" value="proposer" x-model="deplacement.mode" class="mt-1 size-5 accent-marque">
                            <span><span class="font-semibold">Proposer au client</span><span class="block text-texte-2">Il accepte ou refuse dans son espace ; les deux créneaux restent retenus.</span></span>
                        </label>
                    </template>
                    <template x-if="deplacement && !deplacement.peutProposer">
                        <p class="text-texte-2">« Proposer » n'est pas offert ici : le client n'a pas de compte actif pour répondre en ligne, ou il faut le droit « Demandes et rendez-vous ».</p>
                    </template>
                </fieldset>
                <p x-show="deplacement.retireProposition && deplacement.mode === 'appliquer'" class="flex items-start gap-2 rounded-xl bg-proposition-fond px-4 py-3 text-proposition">
                    <x-icone nom="calendar-range" class="mt-0.5 shrink-0" /> <span>L'autre date proposée au client sera retirée.</span></p>
                <div x-show="deplacement?.mode === 'proposer'" class="space-y-1.5">
                    <label for="champ-message-deplacer" class="block font-semibold">Message au client <span class="font-normal text-texte-3">(facultatif)</span></label>
                    <textarea id="champ-message-deplacer" x-model="deplacement.message" rows="2" maxlength="500" class="block w-full rounded-xl border border-bordure-champ bg-carte px-4 py-2.5"></textarea>
                </div>

                <div x-show="deplacement?.alertes?.length" role="alert" class="space-y-2 rounded-xl border-2 border-attente bg-attente-fond p-4 text-attente">
                    <p class="font-bold">Cet horaire sort des règles des clients :</p>
                    <ul class="list-disc pl-6"><template x-for="alerte in (deplacement?.alertes ?? [])" :key="alerte"><li x-text="alerte"></li></template></ul>
                    <label class="flex min-h-11 items-start gap-3 font-semibold text-texte"><input type="checkbox" x-model="deplacement.forcer" class="mt-1 size-5 accent-marque"> <span>Je confirme cet horaire malgré tout</span></label>
                </div>
                <p x-show="deplacement?.erreur" role="alert" class="flex items-start gap-2 rounded-xl bg-erreur-fond px-4 py-3 font-semibold text-refuse" x-text="deplacement?.erreur"></p>

                <div class="flex flex-col gap-3 sm:flex-row">
                    <x-bouton type="submit" x-bind:disabled="envoi || (deplacement.alertes.length > 0 && ! deplacement.forcer)"><x-icone nom="check" /> Déplacer</x-bouton>
                    <x-bouton variante="discret" x-on:click="fermerDeplacement()" x-bind:disabled="envoi">Annuler</x-bouton>
                </div>
            </form>
        </dialog>

        {{-- Créneau vide : prendre un rendez-vous ou bloquer --}}
        <dialog x-ref="dialogueCreneau" aria-labelledby="titre-creneau" class="m-auto w-[min(28rem,calc(100vw-2rem))] rounded-2xl bg-carte p-0 text-texte shadow-douce backdrop:bg-sombre/50"
                x-on:cancel.prevent="fermerCreneau()">
            <div class="space-y-4 p-6" x-show="creneau">
                <h2 id="titre-creneau" class="text-xl font-bold" x-text="creneau?.titre"></h2>
                <div class="flex flex-col gap-3">
                    <template x-if="creneau?.lienRendezVous"><a x-bind:href="creneau.lienRendezVous" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-marque px-6 py-3 font-bold text-white shadow-douce hover:bg-marque-fonce"><x-icone nom="calendar-check" /> Prendre un rendez-vous</a></template>
                    <template x-if="creneau?.lienBloquer"><a x-bind:href="creneau.lienBloquer" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border-2 border-marque bg-carte px-6 py-3 font-bold text-marque hover:bg-pastille"><x-icone nom="calendar-x" /> <span x-text="creneau.libelleBloquer"></span></a></template>
                    <template x-if="creneau?.lienJour"><button type="button" x-on:click="voirJour()" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl px-6 py-3 font-bold text-marque hover:bg-pastille"><x-icone nom="calendar-days" /> Voir la journée</button></template>
                    <x-bouton variante="discret" x-on:click="fermerCreneau()">Fermer</x-bouton>
                </div>
            </div>
        </dialog>

        {{-- Détails, pour qui n'a pas le droit d'ouvrir la fiche du rendez-vous --}}
        <dialog x-ref="dialogueDetails" aria-labelledby="titre-details" class="m-auto w-[min(28rem,calc(100vw-2rem))] rounded-2xl bg-carte p-0 text-texte shadow-douce backdrop:bg-sombre/50">
            <form class="space-y-3 p-6" x-show="details" x-on:submit.prevent="deplacerSansGlisser()">
                <h2 id="titre-details" class="text-xl font-bold" x-text="details?.heures"></h2>
                <p><span class="font-semibold" x-text="details?.client"></span> · <span x-text="details?.service"></span></p>
                <p class="text-texte-2" x-text="details?.libelleStatut"></p>
                {{-- Déplacer sans glisser (WCAG 2.5.7) : la même boîte, avec une date et une heure (revue Pat, D8) --}}
                <template x-if="details?.deplacable">
                    <fieldset class="space-y-3 border-t border-separateur pt-3">
                        <legend class="font-semibold">Déplacer à</legend>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="space-y-1.5"><label for="champ-details-date" class="block font-semibold">Date</label>
                                <input id="champ-details-date" type="date" x-model="details.date" required class="block min-h-12 w-full rounded-xl border border-bordure-champ bg-carte px-3"></div>
                            <div class="space-y-1.5"><label for="champ-details-heure" class="block font-semibold">Heure</label>
                                <input id="champ-details-heure" type="time" step="300" x-model="details.heure" required class="block min-h-12 w-full rounded-xl border border-bordure-champ bg-carte px-3"></div>
                        </div>
                        <x-bouton type="submit" variante="secondaire" class="w-full"><x-icone nom="calendar-range" /> Déplacer…</x-bouton>
                    </fieldset>
                </template>
                <x-bouton variante="discret" x-on:click="$refs.dialogueDetails.close()">Fermer</x-bouton>
            </form>
        </dialog>

        {{-- Icônes des statuts, clonées dans chaque événement : jamais la couleur seule (charte § 3.5) --}}
        @foreach (StatutRendezVous::cases() as $statut)
            <template id="icone-{{ $statut->value }}"><x-icone :nom="$statut->pastille()[2]" class="size-4 shrink-0" /></template>
        @endforeach
        <template id="icone-proposee"><x-icone nom="calendar-range" class="size-4 shrink-0" /></template>
    </div>
</x-layouts.garage>
