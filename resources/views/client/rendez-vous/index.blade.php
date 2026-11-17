@php use App\Support\Format; @endphp
<x-layouts.client titre="Mes rendez-vous">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <h1 class="text-3xl font-extrabold">Mes rendez-vous</h1>
            <p class="text-texte-2">Vous pouvez modifier ou annuler un rendez-vous jusqu'à {{ reglage('rdv.delai_modification_heures') }} h avant.</p>
        </div>
        <x-bouton href="{{ route('client.reservation.nouvelle') }}"><x-icone nom="calendar-check" /> Prendre rendez-vous</x-bouton>
    </div>

    <section aria-labelledby="titre-a-venir" class="space-y-3">
        <h2 id="titre-a-venir" class="text-xl font-bold">À venir</h2>
        @if ($aVenir->isEmpty())
            <p class="rounded-2xl border border-dashed border-bordure-champ bg-carte p-6 text-center text-texte-2">Aucun rendez-vous à venir.</p>
        @else
            <ul class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
                @foreach ($aVenir as $rdv)
                    <li><a href="{{ route('client.rendez-vous.show', $rdv->ref) }}" class="flex flex-col gap-2 px-5 py-4 hover:bg-section sm:flex-row sm:items-center sm:justify-between">
                        <span><span class="block font-bold text-marque">{{ ucfirst(Format::date($rdv->starts_at)) }}, {{ Format::heureRonde($rdv->starts_at) }}</span>
                            <span class="block text-texte-2">{{ $rdv->service->name }}@if ($rdv->vehicle) · {{ $rdv->vehicle->nom() }}@endif</span></span>
                        <x-pastille :etat="$rdv->status" />
                    </a></li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($passes->isNotEmpty())
        <section aria-labelledby="titre-passes" class="space-y-3">
            <h2 id="titre-passes" class="text-xl font-bold">Passés et annulés</h2>
            <ul class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
                @foreach ($passes as $rdv)
                    <li><a href="{{ route('client.rendez-vous.show', $rdv->ref) }}" class="flex flex-col gap-2 px-5 py-4 hover:bg-section sm:flex-row sm:items-center sm:justify-between">
                        <span><span class="block font-bold">{{ ucfirst(Format::date($rdv->starts_at)) }}</span>
                            <span class="block text-texte-2">{{ $rdv->service->name }}@if ($rdv->vehicle) · {{ $rdv->vehicle->nom() }}@endif</span></span>
                        <x-pastille :etat="$rdv->status" />
                    </a></li>
                @endforeach
            </ul>
            {{ $passes->links() }}
        </section>
    @endif
</x-layouts.client>
