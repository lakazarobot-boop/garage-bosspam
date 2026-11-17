@php
    use App\Support\Format;
    use App\Support\Montant;
    $enModification = $rdv !== null;
    $proposition = $rdv?->propositionEnAttente;
    $valeurs = [
        'service' => old('service', $rdv?->service->slug ?? $services->first()?->slug),
        'duree' => (int) old('duree', $rdv ? $rdv->dureeMinutes() : $services->first()?->duration_minutes),
        'date' => old('date', $rdv?->starts_at->toDateString() ?? ($prerempli['date'] ?? null)),
        'heure' => old('heure', $rdv?->starts_at->format('H:i') ?? ($prerempli['heure'] ?? null)),
        'vehicule' => old('vehicule', $rdv ? ($rdv->vehicle?->ref ?? '') : ($vehicules->count() === 1 ? $vehicules->first()->ref : '')),
        'mode' => old('mode', 'appliquer'),
    ];
    $durees = $services->mapWithKeys(fn ($s) => [$s->slug => $s->duration_minutes]);
    $alertes = session('alertes', []);
    $titre = $enModification ? 'Modifier le rendez-vous '.$rdv->ref : 'Rendez-vous pour '.$client->nomComplet();
@endphp
<x-layouts.garage :titre="$titre">
    <div class="space-y-2">
        <a href="{{ $enModification ? route('garage.rendez-vous.show', $rdv) : route('garage.rendez-vous.create') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline">
            <x-icone nom="arrow-left" /> {{ $enModification ? 'Retour au rendez-vous' : 'Choisir un autre client' }}</a>
        <h1 class="text-3xl font-extrabold">{{ $enModification ? 'Modifier le rendez-vous' : 'Nouveau rendez-vous' }}</h1>
        <p class="text-texte-2"><strong class="text-texte">{{ $client->nomComplet() }}</strong> · {{ $client->ref }}@if ($client->phone) · <a href="tel:{{ Format::lienTelephone($client->phone) }}" class="font-semibold text-marque underline underline-offset-4">{{ $client->phone }}</a>@endif</p>
        @unless ($enModification)
            <p class="text-texte-2">Pris par le garage, le rendez-vous est <strong class="text-texte">confirmé d'emblée</strong>. Ni préavis ni limite de {{ reglage('rdv.horizon_jours') }} jours ; hors des heures, un jour fermé ou une période bloquée vous seront signalés.</p>
        @endunless
    </div>

    <form method="POST" action="{{ $enModification ? route('garage.rendez-vous.update', $rdv) : route('garage.rendez-vous.store') }}" class="space-y-6" novalidate
          x-data="formulaireRendezVous(@js($valeurs), @js($durees), @js(route('garage.rendez-vous.heures-libres')), @js($rdv?->ref), @js($enModification))">
        @csrf
        @if ($enModification)
            @method('PUT')
            <input type="hidden" name="version" value="{{ $rdv->empreinte() }}">
        @else
            <input type="hidden" name="client" value="{{ $client->ref }}">
        @endif

        @if ($alertes !== [])
            <div role="alert" class="space-y-3 rounded-2xl border-2 border-attente bg-attente-fond p-5 text-attente">
                <p class="flex items-center gap-2 font-bold"><x-icone nom="circle-alert" /> Cet horaire sort des règles des clients :</p>
                <ul class="list-disc space-y-1 pl-6">
                    @foreach ($alertes as $alerte)<li>{{ $alerte }}</li>@endforeach
                </ul>
                <label class="flex min-h-11 items-start gap-3 font-semibold text-texte">
                    <input type="checkbox" name="forcer" value="1" class="mt-1 size-5 accent-marque">
                    <span>Je confirme cet horaire malgré tout</span>
                </label>
            </div>
        @endif

        <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <legend class="sr-only">Service et véhicule</legend>
            <h2 class="text-lg font-bold" aria-hidden="true">Service et véhicule</h2>
            <div class="space-y-1.5">
                <label for="champ-service" class="block font-semibold">Service</label>
                <select id="champ-service" name="service" x-model="service" x-on:change="serviceChange()"
                        class="block min-h-12 w-full rounded-xl border bg-carte px-4 text-texte {{ $errors->has('service') ? 'border-erreur' : 'border-bordure-champ' }}" @error('service') aria-invalid="true" aria-describedby="champ-service-erreur" @enderror>
                    @foreach ($services as $service)
                        <option value="{{ $service->slug }}" @selected($valeurs['service'] === $service->slug)>{{ $service->name }} — {{ Format::duree($service->duration_minutes) }}, {{ $service->prixInterne() }}{{ $service->is_active ? '' : ' (désactivé)' }}</option>
                    @endforeach
                </select>
                @error('service')<p id="champ-service-erreur" class="flex items-start gap-1.5 text-sm font-semibold text-erreur"><x-icone nom="circle-alert" class="mt-0.5 size-4 shrink-0" /> {{ $message }}</p>@enderror
                @if ($enModification)
                    <p class="text-sm text-texte-3">Changer de service reprend son tarif du jour ; sinon, le prix reste celui de la réservation.</p>
                @endif
            </div>

            <div class="space-y-2" role="radiogroup" aria-labelledby="titre-vehicule">
                <p id="titre-vehicule" class="font-semibold">Véhicule</p>
                @foreach ($vehicules as $vehicule)
                    <label class="flex min-h-11 items-center gap-3 rounded-xl border border-separateur px-4 py-2 has-[:checked]:border-marque has-[:checked]:bg-pastille">
                        <input type="radio" name="vehicule" value="{{ $vehicule->ref }}" x-model="vehicule" class="size-5 accent-marque" @checked($valeurs['vehicule'] === $vehicule->ref)>
                        <span><span class="font-semibold">{{ $vehicule->nom() }}</span> <span class="text-texte-3">{{ $vehicule->mileage !== null ? '· '.number_format($vehicule->mileage, 0, ',', ' ').' km' : '' }}{{ $vehicule->trashed() ? ' · retiré par le client' : '' }}</span></span>
                    </label>
                @endforeach
                <label class="flex min-h-11 items-center gap-3 rounded-xl border border-separateur px-4 py-2 has-[:checked]:border-marque has-[:checked]:bg-pastille">
                    <input type="radio" name="vehicule" value="nouveau" x-model="vehicule" class="size-5 accent-marque" @checked($valeurs['vehicule'] === 'nouveau')>
                    <span class="font-semibold">Ajouter un véhicule à sa fiche</span>
                </label>
                <label class="flex min-h-11 items-center gap-3 rounded-xl border border-separateur px-4 py-2 has-[:checked]:border-marque has-[:checked]:bg-pastille">
                    <input type="radio" name="vehicule" value="" x-model="vehicule" class="size-5 accent-marque" @checked($valeurs['vehicule'] === '')>
                    <span>Sans véhicule précis</span>
                </label>
                @error('vehicule')<p class="flex items-start gap-1.5 text-sm font-semibold text-erreur"><x-icone nom="circle-alert" class="mt-0.5 size-4 shrink-0" /> {{ $message }}</p>@enderror
                <div x-cloak x-show="vehicule === 'nouveau'" class="grid gap-4 rounded-xl bg-section p-4 sm:grid-cols-2">
                    <x-champ nom="nouveau_make" libelle="Marque" maxlength="60" />
                    <x-champ nom="nouveau_model" libelle="Modèle" maxlength="60" />
                    <x-champ nom="nouveau_year" libelle="Année" type="number" min="1900" max="2050" inputmode="numeric" :facultatif="true" />
                    <x-champ nom="nouveau_mileage" libelle="Kilométrage" inputmode="numeric" :facultatif="true" />
                </div>
            </div>
        </fieldset>

        <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <legend class="sr-only">Date et heure</legend>
            <h2 class="text-lg font-bold" aria-hidden="true">Date et heure</h2>
            @if ($proposition)
                <p class="flex items-start gap-2 rounded-xl bg-proposition-fond px-4 py-3 text-proposition"><x-icone nom="calendar-range" class="mt-0.5 shrink-0" />
                    <span>Une autre date attend la réponse du client : {{ Format::date($proposition->starts_at) }}, {{ Format::heureRonde($proposition->starts_at) }}. Changer l'heure ici la remplace.</span></p>
            @endif
            <div class="grid gap-5 sm:grid-cols-3">
                <x-champ nom="date" libelle="Date" type="date" :valeur="$valeurs['date']" x-model="date" x-on:change="charger()" />
                <x-champ nom="heure" libelle="Heure" type="time" step="300" :valeur="$valeurs['heure']" x-model="heure" />
                <x-champ nom="duree" libelle="Durée (minutes)" type="number" min="15" max="600" step="5" inputmode="numeric" :valeur="$valeurs['duree']" x-model.number="duree" x-on:change="charger()" />
            </div>
            <div x-cloak x-show="date" class="space-y-2" aria-live="polite">
                <p class="font-semibold" x-show="!charge && heures.length"><span x-text="jour"></span> : heures libres dans vos heures d'ouverture</p>
                <p class="text-texte-2" x-show="!charge && date && heures.length === 0">Aucune heure libre ce jour-là dans vos heures d'ouverture. Vous pouvez quand même saisir une heure : elle vous sera signalée.</p>
                <ul class="flex flex-wrap gap-2" x-show="heures.length">
                    <template x-for="h in heures" :key="h.valeur">
                        <li><button type="button" x-on:click="heure = h.valeur" x-text="h.libelle"
                                    x-bind:aria-pressed="(heure === h.valeur).toString()"
                                    class="min-h-11 rounded-xl border px-4 font-semibold"
                                    x-bind:class="heure === h.valeur ? 'border-marque bg-marque text-white' : 'border-bordure-champ bg-carte text-marque hover:bg-pastille'"></button></li>
                    </template>
                </ul>
            </div>

            @if ($enModification)
                <div class="space-y-3 border-t border-separateur pt-5" role="radiogroup" aria-labelledby="titre-mode">
                    <p id="titre-mode" class="font-semibold">Si la date ou l'heure change</p>
                    <label class="flex min-h-11 items-start gap-3">
                        <input type="radio" name="mode" value="appliquer" x-model="mode" class="mt-1 size-5 accent-marque" @checked($valeurs['mode'] === 'appliquer')>
                        <span><span class="font-semibold">Appliquer et avertir</span><span class="block text-texte-2">Le rendez-vous est déplacé et confirmé ; le client le voit dans son espace (et le recevra par courriel à l'étape 6).</span></span>
                    </label>
                    @if ($client->peutRepondreEnLigne())
                        <label class="flex min-h-11 items-start gap-3">
                            <input type="radio" name="mode" value="proposer" x-model="mode" class="mt-1 size-5 accent-marque" @checked($valeurs['mode'] === 'proposer')>
                            <span><span class="font-semibold">Proposer au client</span><span class="block text-texte-2">Il accepte ou refuse dans son espace ; d'ici là, les deux créneaux restent retenus.</span></span>
                        </label>
                    @else
                        <p class="flex items-start gap-2 text-texte-2"><x-icone nom="lock" class="mt-0.5 shrink-0 text-texte-3" />
                            <span>« Proposer au client » n'est pas possible : il n'a pas de compte actif pour répondre en ligne. Appliquez le changement et prévenez-le par téléphone.</span></p>
                    @endif
                    <div x-cloak x-show="mode === 'proposer'">
                        <x-champ-zone nom="message" libelle="Message au client" :lignes="2" maxlength="500" :facultatif="true" aide="Par exemple : « Je peux passer plutôt mardi matin. »" />
                    </div>
                </div>
            @endif
        </fieldset>

        <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <legend class="sr-only">Adresse et frais</legend>
            <h2 class="text-lg font-bold" aria-hidden="true">Adresse d'intervention</h2>
            <x-champ nom="address_line" libelle="Adresse" autocomplete="off" maxlength="190" :valeur="$rdv?->address_line ?? $client->address_line" />
            <div class="grid gap-5 sm:grid-cols-2">
                <x-champ nom="city" libelle="Ville" maxlength="80" :valeur="$rdv?->city ?? $client->city" />
                <x-champ nom="postal_code" libelle="Code postal" maxlength="7" :valeur="$rdv?->postal_code ?? $client->postal_code" aide="Comme H2X 1Y4" />
            </div>
            <x-champ nom="frais" libelle="Frais de déplacement ($)" inputmode="decimal" maxlength="12" :facultatif="true"
                     :valeur="$rdv ? Montant::versSaisie($rdv->travel_fee_cents) : null"
                     aide="Vide = selon vos réglages : gratuit sur l'île, {{ Format::montant((int) reglage('deplacement.frais_hors_ile_cents')) }} hors de l'île." />
        </fieldset>

        <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <legend class="sr-only">Notes</legend>
            <h2 class="text-lg font-bold" aria-hidden="true">Notes</h2>
            @unless ($enModification)
                <x-champ-zone nom="notes_client" libelle="Mot du client" :lignes="2" maxlength="1000" :facultatif="true" aide="Ce que le client vous a dit au téléphone. Il le verra dans son espace." />
            @endunless
            <x-champ-zone nom="notes_internes" libelle="Notes internes" :lignes="3" maxlength="2000" :facultatif="true" :valeur="$rdv?->internal_notes" aide="Pour le garage seulement : le client ne les voit jamais." />
        </fieldset>

        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton type="submit"><x-icone nom="check" /> {{ $enModification ? 'Enregistrer' : 'Prendre le rendez-vous' }}</x-bouton>
            <x-bouton variante="discret" :href="$enModification ? route('garage.rendez-vous.show', $rdv) : route('garage.rendez-vous')">Annuler</x-bouton>
        </div>
    </form>

</x-layouts.garage>
