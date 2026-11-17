@php
    use App\Enums\StatutDemande;
    use App\Support\Format;
@endphp
<x-layouts.garage titre="Demandes">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Demandes</h1>
        <p class="text-texte-2">Les demandes envoyées par des visiteurs depuis le site. Convertissez-les en client, refusez-les ou archivez-les.</p>
    </div>

    <nav aria-label="Filtrer par état" class="flex flex-wrap gap-2">
        @foreach (StatutDemande::cases() as $etat)
            @php($actif = $statut === $etat)
            <a href="{{ route('garage.demandes', ['statut' => $etat->value]) }}" @if ($actif) aria-current="true" @endif
               class="inline-flex min-h-11 items-center gap-2 rounded-full border px-4 font-semibold {{ $actif ? 'border-marque bg-marque text-white' : 'border-separateur bg-carte text-texte-2 hover:border-marque hover:text-marque' }}">
                {{ $etat->libelle() }} <span class="rounded-full px-2 text-sm {{ $actif ? 'bg-white text-marque' : 'bg-section text-texte' }}">{{ $compteurs[$etat->value] ?? 0 }}</span>
            </a>
        @endforeach
    </nav>

    @if ($demandes->isEmpty())
        <p class="rounded-2xl border border-dashed border-bordure-champ bg-carte p-8 text-center text-texte-2">Aucune demande dans cette liste.</p>
    @else
        <ul class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
            @foreach ($demandes as $demande)
                <li><a href="{{ route('garage.demandes.show', $demande) }}" class="flex flex-col gap-2 px-5 py-4 hover:bg-section sm:flex-row sm:items-center sm:justify-between">
                    <span class="min-w-0 space-y-0.5">
                        <span class="block font-bold text-marque">{{ $demande->nomComplet() }} <span class="font-normal text-texte-3">· {{ $demande->ref }}</span></span>
                        <span class="block text-texte-2">{{ $demande->service?->name ?? 'Soumission' }}@if ($demande->vehicule()) · {{ $demande->vehicule() }}@endif · {{ $demande->city }}</span>
                        <span class="block text-sm text-texte-3">Reçue le {{ Format::dateHeure($demande->created_at) }}</span>
                    </span>
                    <x-pastille :etat="$demande->status" />
                </a></li>
            @endforeach
        </ul>
        {{ $demandes->links() }}
    @endif
</x-layouts.garage>
