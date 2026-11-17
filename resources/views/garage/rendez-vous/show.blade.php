@php
    use App\Enums\StatutRendezVous as Statut;
    use App\Enums\TypePrix;
    use App\Support\Format;
    $personne = auth('garage')->user();
    $client = $rdv->client;
    $vehicule = $rdv->vehicle;
    $proposition = $rdv->propositionEnAttente;
    $prixCopie = match (true) {
        ! $rdv->price_type->demandeUnMontant() => 'sur soumission',
        $rdv->price_cents === null => 'montant à saisir',
        $rdv->price_type === TypePrix::APartirDe => 'à partir de '.Format::montant($rdv->price_cents),
        default => Format::montant($rdv->price_cents),
    };
    $commence = $rdv->starts_at->isPast();
    $jourArrive = $rdv->starts_at->copy()->startOfDay()->lte(today());
    $estVidange = $rdv->service->slug === 'changement-d-huile';
@endphp
<x-layouts.garage :titre="'Rendez-vous '.$rdv->ref">
    <div class="space-y-2">
        <a href="{{ route('garage.rendez-vous') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Rendez-vous</a>
        <h1 class="text-3xl font-extrabold">{{ ucfirst(Format::date($rdv->starts_at)) }}, {{ Format::heureRonde($rdv->starts_at) }}</h1>
        <p class="flex flex-wrap items-center gap-3"><x-pastille :etat="$rdv->status" />
            <span class="text-texte-3">{{ $rdv->ref }} · {{ $rdv->source === 'garage' ? 'pris par le garage' : 'réservé en ligne' }} · de {{ Format::heureRonde($rdv->starts_at) }} à {{ Format::heureRonde($rdv->ends_at) }}, puis {{ Format::duree($rdv->buffer_minutes ?: 0) }} de route</span></p>
    </div>

    @if ($rdv->status_reason)
        <p class="rounded-xl bg-section px-4 py-3 text-texte-2"><strong class="text-texte">Motif donné au client :</strong> « {{ $rdv->status_reason }} »</p>
    @endif

    @if ($proposition)
        <section aria-labelledby="titre-proposition" class="space-y-2 rounded-2xl border-2 border-proposition bg-proposition-fond p-5 text-proposition">
            <h2 id="titre-proposition" class="flex items-center gap-2 font-bold"><x-icone nom="calendar-range" /> Autre date proposée au client</h2>
            <p class="text-texte"><strong>{{ ucfirst(Format::date($proposition->starts_at)) }}, {{ Format::heureRonde($proposition->starts_at) }}</strong>
                (au lieu de {{ Format::date($rdv->starts_at) }}, {{ Format::heureRonde($rdv->starts_at) }}), envoyée le {{ Format::dateHeure($proposition->created_at) }}.</p>
            @if ($proposition->message)<p class="text-texte">Votre message : « {{ $proposition->message }} »</p>@endif
            <p class="text-texte-2">{{ $proposition->starts_at->isPast() ? 'Cette date est passée sans réponse : elle tombera d\'elle-même et le rendez-vous reviendra dans « À traiter ».' : 'Les deux créneaux restent retenus jusqu\'à sa réponse.' }}</p>
            <form method="POST" action="{{ route('garage.rendez-vous.retirer-proposition', $rdv) }}">@csrf
                <x-bouton type="submit" variante="secondaire" class="px-4"><x-icone nom="x" /> Retirer cette proposition</x-bouton></form>
        </section>
    @endif

    {{-- Actions, selon le statut (modélisation § 3) --}}
    @if ($rdv->status->retientUnCreneau())
        <section aria-labelledby="titre-actions" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-actions" class="text-lg font-bold">Traiter</h2>
            <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                @if ($rdv->status === Statut::EnAttente && ! $commence)
                    <form method="POST" action="{{ route('garage.rendez-vous.accepter', $rdv) }}">@csrf <input type="hidden" name="version" value="{{ $rdv->empreinte() }}">
                        <x-bouton type="submit" class="w-full sm:w-auto"><x-icone nom="check" /> Accepter</x-bouton></form>
                @endif
                <x-bouton variante="secondaire" :href="route('garage.rendez-vous.edit', $rdv)"><x-icone nom="pencil" /> Modifier ou déplacer</x-bouton>
                @if ($rdv->status === Statut::Confirme && $commence)
                    <form method="POST" action="{{ route('garage.rendez-vous.absent', $rdv) }}">@csrf
                        <x-bouton type="submit" variante="discret" class="w-full sm:w-auto"><x-icone nom="user-x" /> Client absent</x-bouton></form>
                @endif
            </div>

            @if ($rdv->status === Statut::Confirme && $jourArrive)
                <form method="POST" action="{{ route('garage.rendez-vous.terminer', $rdv) }}" class="space-y-4 border-t border-separateur pt-5" novalidate>
                    @csrf
                    <h3 class="font-bold">Marquer terminé</h3>
                    @if ($vehicule)
                        <x-champ nom="kilometrage" libelle="Kilométrage relevé au compteur" inputmode="numeric" sac="terminer" class="sm:max-w-xs"
                                 aide="Dernier relevé : {{ $vehicule->mileage !== null ? number_format($vehicule->mileage, 0, ',', ' ').' km' : 'aucun' }}. Met à jour le véhicule." />
                        @if ($errors->terminer->has('kilometrage') && old('kilometrage') !== null)
                            <label class="flex min-h-11 items-start gap-3"><input type="checkbox" name="confirmer_km" value="1" class="mt-1 size-5 accent-marque"> <span>Je confirme ce kilométrage</span></label>
                        @endif
                        <label class="flex min-h-11 items-start gap-3">
                            {{-- Le 0 caché garde la case DÉCOCHÉE après une erreur (revue Pat, P12) --}}
                            <input type="hidden" name="vidange" value="0">
                            <input type="checkbox" name="vidange" value="1" class="mt-1 size-5 accent-marque" @checked((string) old('vidange', $estVidange ? '1' : '0') === '1')>
                            <span><span class="font-semibold">Vidange faite</span><span class="block text-texte-2">Met à jour le suivi de vidange du véhicule (date du rendez-vous et kilométrage relevé).</span></span>
                        </label>
                    @else
                        <p class="text-texte-2">Aucun véhicule n'est attaché à ce rendez-vous : rien à mettre à jour.</p>
                    @endif
                    <x-bouton type="submit" variante="secondaire" class="px-4"><x-icone nom="circle-check" /> Terminé</x-bouton>
                </form>
            @elseif ($rdv->status === Statut::Confirme)
                <p class="text-texte-2">« Terminé » et « absent » seront possibles à partir du jour du rendez-vous.</p>
            @endif

            <div class="grid gap-5 border-t border-separateur pt-5 {{ $rdv->status === Statut::EnAttente ? 'lg:grid-cols-2' : '' }}">
                @if ($rdv->status === Statut::EnAttente)
                    <form method="POST" action="{{ route('garage.rendez-vous.refuser', $rdv) }}" class="space-y-3" novalidate>
                        @csrf
                        <x-champ-zone nom="motif_refus" libelle="Refuser : motif pour le client" :lignes="2" maxlength="500" sac="refus" aide="Le client le verra dans son espace." />
                        <x-bouton type="submit" variante="danger" class="px-4"><x-icone nom="ban" /> Refuser</x-bouton>
                    </form>
                @endif
                <form method="POST" action="{{ route('garage.rendez-vous.annuler', $rdv) }}" class="space-y-3" novalidate>
                    @csrf
                    <x-champ-zone nom="motif_annulation" libelle="Annuler : motif pour le client" :lignes="2" maxlength="500" sac="annulation" aide="Le créneau est libéré ; le client verra le motif." />
                    <x-bouton type="submit" variante="danger" class="px-4"><x-icone nom="x" /> Annuler le rendez-vous</x-bouton>
                </form>
            </div>
        </section>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <section aria-labelledby="titre-client" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-client" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="user-round" class="text-marque" /> Client</h2>
            @if ($client)
                <p class="text-xl font-bold">{{ $client->nomComplet() }}@if ($client->trashed()) <span class="text-base font-semibold text-refuse">(fiche à la corbeille)</span>@endif</p>
                @if ($client->phone)<p><a href="tel:{{ Format::lienTelephone($client->phone) }}" class="inline-flex min-h-11 items-center gap-2 font-bold text-marque underline underline-offset-4"><x-icone nom="phone" /> {{ $client->phone }}</a></p>@endif
                <p class="break-all text-texte-2">{{ $client->email }}</p>
                @if ($personne->can('clients') && ! $client->trashed())
                    <p><a href="{{ route('garage.clients.show', $client) }}" class="inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4">Fiche du client <x-icone nom="chevron-right" class="size-4" /></a></p>
                @endif
            @endif
        </section>

        <section aria-labelledby="titre-vehicule" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-vehicule" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="car" class="text-marque" /> Véhicule</h2>
            @if ($vehicule)
                <p class="text-xl font-bold">{{ $vehicule->nom() }}@if ($vehicule->trashed()) <span class="text-base font-semibold text-texte-3">(retiré par le client)</span>@endif</p>
                <p class="text-texte-2">{{ $vehicule->mileage !== null ? number_format($vehicule->mileage, 0, ',', ' ').' km' : 'Kilométrage à renseigner' }}@if ($vehicule->plate) · {{ $vehicule->plate }}@endif</p>
                <p class="flex flex-wrap items-center gap-2 text-texte-2">Vidange : <x-pastille :etat="$vehicule->etatVidange()" /></p>
                @if ($vehicule->tire_season)<p class="text-texte-2">Pneus : {{ $vehicule->tire_season->libelle() }}{{ $vehicule->tire_size ? ', '.$vehicule->tire_size : '' }}</p>@endif
            @else
                <p class="text-texte-2">Aucun véhicule précisé.</p>
            @endif
        </section>

        <section aria-labelledby="titre-adresse" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-adresse" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="map-pin" class="text-marque" /> Adresse</h2>
            <p class="font-bold">{{ $rdv->address_line }}<br>{{ $rdv->city }} {{ $rdv->postal_code }}</p>
            <p class="text-texte-2">{{ $rdv->travel_zone->libelle() }}</p>
            <p><a href="{{ $rdv->lienItineraire() }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center gap-2 font-bold text-marque underline underline-offset-4"><x-icone nom="navigation" /> Itinéraire</a></p>
        </section>

        <section aria-labelledby="titre-estimation" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-estimation" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="calculator" class="text-marque" /> {{ $rdv->service->name }}</h2>
            <p class="text-texte-2">Prix copié à la réservation : <strong class="text-texte">{{ $prixCopie }}</strong>{{ $rdv->price_shown ? '' : ' (non montré au client)' }}.</p>
            @include('client._estimation', ['estimation' => $rdv->estimation(), 'typePrix' => $rdv->price_type, 'nomService' => 'Ce que voit le client'])
        </section>
    </div>

    @if ($rdv->client_notes || $rdv->internal_notes)
        <section aria-labelledby="titre-notes" class="grid gap-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce sm:grid-cols-2">
            <h2 id="titre-notes" class="sr-only">Notes</h2>
            @if ($rdv->client_notes)<div><h3 class="font-semibold text-texte-3">Mot du client</h3><p class="whitespace-pre-line">{{ $rdv->client_notes }}</p></div>@endif
            @if ($rdv->internal_notes)<div><h3 class="font-semibold text-texte-3">Notes internes</h3><p class="whitespace-pre-line">{{ $rdv->internal_notes }}</p></div>@endif
        </section>
    @endif

    @if ($rdv->photos->isNotEmpty())
        <ul class="grid grid-cols-3 gap-3 sm:grid-cols-6" aria-label="Photos jointes">
            @foreach ($rdv->photos as $photo)
                <li>
                    @if ($photo->estAffichable())
                        <a href="{{ route('garage.photo', $photo->ref) }}" target="_blank" rel="noopener"><img src="{{ route('garage.photo', $photo->ref) }}" alt="Photo jointe au rendez-vous" class="aspect-square w-full rounded-xl object-cover" loading="lazy"></a>
                    @else
                        <a href="{{ route('garage.photo', $photo->ref) }}" class="flex aspect-square items-center justify-center rounded-xl bg-section p-2 text-center text-sm font-semibold text-marque underline">Photo HEIC</a>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach ([['titre-hist-client', 'Ses 5 derniers rendez-vous', $derniersDuClient], ['titre-hist-vehicule', 'Les 5 derniers de ce véhicule', $derniersDuVehicule]] as [$id, $titre, $liste])
            <section aria-labelledby="{{ $id }}" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
                <h2 id="{{ $id }}" class="text-lg font-bold">{{ $titre }}</h2>
                @forelse ($liste as $autre)
                    <a href="{{ route('garage.rendez-vous.show', $autre) }}" class="flex flex-wrap items-center justify-between gap-2 rounded-xl px-2 py-2 hover:bg-section">
                        <span><span class="block font-semibold text-marque">{{ Format::dateCourte($autre->starts_at) }}</span><span class="block text-texte-2">{{ $autre->service->name }} · {{ $autre->ref }}</span></span>
                        <x-pastille :etat="$autre->status" />
                    </a>
                @empty
                    <p class="text-texte-2">Aucun autre.</p>
                @endforelse
            </section>
        @endforeach
    </div>

    <section aria-labelledby="titre-journal" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-journal" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="scroll-text" class="text-marque" /> Journal du rendez-vous</h2>
        <ol class="space-y-2">
            @foreach ($rdv->evenements as $evenement)
                <li class="flex flex-wrap justify-between gap-2 border-b border-separateur pb-2 last:border-0">
                    <span><span class="font-semibold">{{ $evenement->libelle() }}</span> <span class="text-texte-2">· {{ $evenement->auteur() }}</span></span>
                    <span class="text-sm text-texte-3">{{ Format::dateHeure($evenement->created_at) }}</span>
                </li>
            @endforeach
        </ol>
    </section>
</x-layouts.garage>
