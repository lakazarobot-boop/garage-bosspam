@php
    use App\Enums\StatutRendezVous;
    use App\Http\Controllers\Garage\RendezVousController;
@endphp
<x-layouts.garage titre="Rendez-vous">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <h1 class="text-3xl font-extrabold">Rendez-vous</h1>
            <p class="text-texte-2">Tous les rendez-vous, du plus proche au plus lointain. Cherchez par client, plaque ou référence.</p>
        </div>
        <x-bouton href="{{ route('garage.rendez-vous.create') }}"><x-icone nom="plus" /> Nouveau rendez-vous</x-bouton>
    </div>

    <nav aria-label="Période" class="flex flex-wrap gap-2">
        @foreach (RendezVousController::PERIODES as $cle => $libelle)
            @php($actif = $periode === $cle)
            <a href="{{ route('garage.rendez-vous', array_filter(['periode' => $cle, 'statut' => $statut?->value, 'q' => $recherche ?: null])) }}" @if ($actif) aria-current="true" @endif
               class="inline-flex min-h-11 items-center rounded-full border px-4 font-semibold {{ $actif ? 'border-marque bg-marque text-white' : 'border-separateur bg-carte text-texte-2 hover:border-marque hover:text-marque' }}">{{ $libelle }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('garage.rendez-vous') }}" class="grid gap-3 rounded-2xl border border-separateur bg-carte p-4 shadow-douce sm:grid-cols-[1fr_14rem_auto] sm:items-end" role="search">
        <input type="hidden" name="periode" value="{{ $periode }}">
        <x-champ nom="q" libelle="Chercher" type="search" :valeur="$recherche" aide="Nom, téléphone, courriel, plaque ou RDV-…" />
        <x-champ-choix nom="statut" libelle="Statut" :options="['' => 'Tous les statuts'] + collect(StatutRendezVous::cases())->mapWithKeys(fn ($s) => [$s->value => $s->libelle()])->all()" :valeur="$statut?->value ?? ''" />
        <x-bouton type="submit" variante="secondaire" class="px-4"><x-icone nom="search" /> Filtrer</x-bouton>
    </form>

    @if ($rendezVous->isEmpty())
        <p class="rounded-2xl border border-dashed border-bordure-champ bg-carte p-8 text-center text-texte-2">Aucun rendez-vous dans cette liste.</p>
    @else
        <ul class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
            @foreach ($rendezVous as $rdv)
                <li>@include('garage.rendez-vous._ligne', ['rdv' => $rdv])</li>
            @endforeach
        </ul>
        {{ $rendezVous->links() }}
    @endif
</x-layouts.garage>
