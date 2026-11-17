{{-- Dossier du client vu par le garage (cahier M3) : véhicules et entretien, rendez-vous, demandes.
     Étape 4 : chaque rendez-vous ouvre sa fiche, et le garage prend un rendez-vous pour ce client
     (droit « Demandes et rendez-vous »). --}}
@php use App\Support\Format; @endphp
<div class="grid gap-6 lg:grid-cols-2">
    <section aria-labelledby="titre-vehicules" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-vehicules" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="car" class="text-marque" /> Véhicules</h2>
        @forelse ($vehicules as $vehicule)
            <article class="space-y-2 rounded-xl border border-separateur p-4">
                <h3 class="font-bold">{{ $vehicule->nom() }} <span class="font-normal text-texte-3">· {{ $vehicule->ref }}</span></h3>
                <p class="text-texte-2">{{ $vehicule->mileage !== null ? number_format($vehicule->mileage, 0, ',', ' ').' km' : 'Kilométrage à renseigner' }}@if ($vehicule->plate) · {{ $vehicule->plate }}@endif @if ($vehicule->vin) · NIV {{ $vehicule->vin }}@endif</p>
                <p class="flex flex-wrap items-center gap-2 text-texte-2">Vidange : <x-pastille :etat="$vehicule->etatVidange()" />
                    @if ($vehicule->tire_season) <span>{{ $vehicule->tire_season->libelle() }}{{ $vehicule->tire_size ? ', '.$vehicule->tire_size : '' }}</span>@endif</p>
                @if ($vehicule->notes)<p class="whitespace-pre-line text-texte-2">{{ $vehicule->notes }}</p>@endif
                @if ($vehicule->photos->isNotEmpty())
                    <ul class="flex flex-wrap gap-2" aria-label="Photos de {{ $vehicule->nom() }}">
                        @foreach ($vehicule->photos as $photo)
                            <li><a href="{{ route('garage.photo', $photo->ref) }}" target="_blank" rel="noopener" class="block size-16 overflow-hidden rounded-lg border border-separateur">
                                @if ($photo->estAffichable())
                                    <img src="{{ route('garage.photo', $photo->ref) }}" alt="Photo du véhicule" class="size-full object-cover" loading="lazy">
                                @else
                                    <span class="flex size-full items-center justify-center bg-section text-sm font-semibold text-marque">HEIC</span>
                                @endif
                            </a></li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @empty
            <p class="text-texte-2">Aucun véhicule. Le client les ajoute dans son espace ; le garage peut en ajouter un en prenant un rendez-vous.</p>
        @endforelse
    </section>

    <section aria-labelledby="titre-rendez-vous" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="titre-rendez-vous" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="calendar-check" class="text-marque" /> Rendez-vous</h2>
            @can('rendez_vous')
                @if ($client->status->value !== 'desactive' && ! $client->trashed())
                    <x-bouton variante="secondaire" href="{{ route('garage.rendez-vous.create', ['client' => $client->ref]) }}" class="px-4"><x-icone nom="plus" /> Prendre un rendez-vous</x-bouton>
                @endif
            @endcan
        </div>
        @forelse ($rendezVous as $rdv)
            @can('rendez_vous')
                <a href="{{ route('garage.rendez-vous.show', $rdv) }}" class="flex flex-wrap items-center justify-between gap-2 border-b border-separateur pb-3 last:border-0 hover:bg-section">
                    <span><span class="block font-semibold text-marque">{{ ucfirst(Format::date($rdv->starts_at)) }}, {{ Format::heureRonde($rdv->starts_at) }}</span>
                        <span class="block text-texte-2">{{ $rdv->service->name }}@if ($rdv->vehicle) · {{ $rdv->vehicle->nom() }}@endif · {{ $rdv->ref }}</span></span>
                    <x-pastille :etat="$rdv->status" />
                </a>
            @else
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-separateur pb-3 last:border-0">
                    <span><span class="block font-semibold">{{ ucfirst(Format::date($rdv->starts_at)) }}, {{ Format::heureRonde($rdv->starts_at) }}</span>
                        <span class="block text-texte-2">{{ $rdv->service->name }}@if ($rdv->vehicle) · {{ $rdv->vehicle->nom() }}@endif · {{ $rdv->ref }}</span></span>
                    <x-pastille :etat="$rdv->status" />
                </div>
            @endcan
        @empty
            <p class="text-texte-2">Aucun rendez-vous pour l'instant.</p>
        @endforelse
        @if ($demandes->isNotEmpty())
            <h3 class="pt-2 font-bold">Demandes envoyées depuis le site</h3>
            <ul class="space-y-1">
                @foreach ($demandes as $demande)
                    <li class="text-texte-2">
                        @can('rendez_vous')
                            <a href="{{ route('garage.demandes.show', $demande) }}" class="font-semibold text-marque underline underline-offset-4">{{ $demande->ref }}</a>
                        @else
                            {{ $demande->ref }}
                        @endcan
                        · {{ Format::dateCourte($demande->created_at) }} · {{ $demande->status->libelle() }}
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
