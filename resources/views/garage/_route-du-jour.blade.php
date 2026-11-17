{{-- « La route du jour » (modélisation § 8) : ce que le garagiste consulte sur son téléphone le matin. --}}
@php use App\Support\Format; @endphp
<section aria-labelledby="titre-route" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="titre-route" class="flex items-center gap-3 text-lg font-bold">
            <span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone nom="route" /></span>
            La route du jour <span class="font-normal text-texte-3">({{ $routeDuJour->count() }})</span>
        </h2>
        <x-bouton variante="secondaire" href="{{ route('garage.rendez-vous.create') }}" class="px-4"><x-icone nom="plus" /> Nouveau rendez-vous</x-bouton>
    </div>
    @if ($routeDuJour->isEmpty())
        <p class="text-texte-2">Aucun rendez-vous aujourd'hui.</p>
    @else
        <ol class="space-y-3">
            @foreach ($routeDuJour as $rdv)
                <li class="space-y-2 rounded-xl border border-separateur p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <a href="{{ route('garage.rendez-vous.show', $rdv) }}" class="text-xl font-bold text-marque underline-offset-4 hover:underline">{{ Format::heureRonde($rdv->starts_at) }} · {{ $rdv->client?->nomComplet() }}</a>
                        <x-pastille :etat="$rdv->status" />
                    </div>
                    <p class="text-texte-2">{{ $rdv->service->name }} · jusqu'à {{ Format::heureRonde($rdv->ends_at) }}@if ($rdv->vehicle) · {{ $rdv->vehicle->nom() }}@endif</p>
                    @if ($rdv->vehicle)<p class="flex flex-wrap items-center gap-2 text-texte-2">Vidange : <x-pastille :etat="$rdv->vehicle->etatVidange()" /></p>@endif
                    <p class="font-semibold">{{ $rdv->address_line }}, {{ $rdv->city }}</p>
                    <p class="flex flex-wrap gap-x-5">
                        <a href="{{ $rdv->lienItineraire() }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque underline underline-offset-4"><x-icone nom="navigation" /> Itinéraire</a>
                        @if ($rdv->client?->phone)<a href="tel:{{ Format::lienTelephone($rdv->client->phone) }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque underline underline-offset-4"><x-icone nom="phone" /> {{ $rdv->client->phone }}</a>@endif
                    </p>
                </li>
            @endforeach
        </ol>
    @endif
</section>
