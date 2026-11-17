{{-- Une ligne de rendez-vous dans une liste du garage. Paramètres : $rdv, et facultatif $note (pourquoi il est là). --}}
@php use App\Support\Format; @endphp
<a href="{{ route('garage.rendez-vous.show', $rdv) }}" class="flex flex-col gap-2 px-5 py-4 hover:bg-section sm:flex-row sm:items-center sm:justify-between">
    <span class="min-w-0 space-y-0.5">
        <span class="block font-bold text-marque">{{ ucfirst(Format::date($rdv->starts_at)) }}, {{ Format::heureRonde($rdv->starts_at) }}
            @if ($rdv->starts_at->isPast() && $rdv->status->retientUnCreneau())<span class="font-semibold text-refuse"> · date passée</span>@endif</span>
        <span class="block font-semibold">{{ $rdv->client?->nomComplet() ?? 'Client supprimé' }} <span class="font-normal text-texte-3">· {{ $rdv->ref }}</span></span>
        <span class="block text-texte-2">{{ $rdv->service->name }}@if ($rdv->vehicle) · {{ $rdv->vehicle->nom() }}@endif · {{ $rdv->city }}</span>
        @isset($note)<span class="block text-sm font-semibold text-attente">{{ $note }}</span>@endisset
    </span>
    <x-pastille :etat="$rdv->status" />
</a>
