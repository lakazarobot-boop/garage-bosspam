@php
    $filtres = [
        ['valeur' => null, 'libelle' => 'Tous', 'total' => $compteurs->sum()],
        ['valeur' => \App\Enums\StatutClient::Actif, 'libelle' => 'Actifs', 'total' => $compteurs['actif'] ?? 0],
        ['valeur' => \App\Enums\StatutClient::Invite, 'libelle' => 'En attente d\'activation', 'total' => $compteurs['invite'] ?? 0],
        ['valeur' => \App\Enums\StatutClient::Desactive, 'libelle' => 'Désactivés', 'total' => $compteurs['desactive'] ?? 0],
    ];
@endphp
<x-layouts.garage titre="Clients">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <h1 class="text-3xl font-extrabold">Clients</h1>
            <p class="text-texte-2">Créez la fiche d'un client : un code d'activation est préparé pour lui.</p>
        </div>
        <x-bouton href="{{ route('garage.clients.create') }}"><x-icone nom="user-plus" /> Nouveau client</x-bouton>
    </div>

    <form method="GET" action="{{ route('garage.clients') }}" role="search" class="flex flex-col gap-3 sm:flex-row sm:items-end">
        @if ($statut)
            <input type="hidden" name="statut" value="{{ $statut->value }}">
        @endif
        <div class="flex-1 space-y-1.5">
            <label for="recherche" class="block font-semibold">Rechercher un client</label>
            <input id="recherche" name="q" type="search" value="{{ $recherche }}" placeholder="Nom, courriel, téléphone ou CL-…"
                   class="block min-h-12 w-full rounded-xl border border-bordure-champ bg-carte px-4 py-2.5">
        </div>
        <x-bouton type="submit" variante="secondaire"><x-icone nom="search" /> Rechercher</x-bouton>
    </form>

    <nav aria-label="Filtrer par état du compte" class="-mt-2 flex flex-wrap gap-2">
        @foreach ($filtres as $filtre)
            @php($actif = $statut === $filtre['valeur'])
            <a href="{{ route('garage.clients', array_filter(['statut' => $filtre['valeur']?->value, 'q' => $recherche ?: null])) }}"
               @if ($actif) aria-current="true" @endif
               class="inline-flex min-h-11 items-center gap-2 rounded-full border px-4 font-semibold {{ $actif ? 'border-marque bg-marque text-white' : 'border-separateur bg-carte text-texte-2 hover:border-marque hover:text-marque' }}">
                {{ $filtre['libelle'] }} <span class="rounded-full px-2 text-sm {{ $actif ? 'bg-white text-marque' : 'bg-section text-texte' }}">{{ $filtre['total'] }}</span>
            </a>
        @endforeach
    </nav>

    @if ($clients->isEmpty())
        <div class="space-y-3 rounded-2xl border border-dashed border-bordure-champ bg-carte p-8 text-center">
            <span class="mx-auto flex size-12 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone nom="users" class="size-6" /></span>
            @if ($recherche || $statut)
                <p class="font-bold">Aucun client ne correspond à cette recherche.</p>
                <p><a href="{{ route('garage.clients') }}" class="font-semibold text-marque underline underline-offset-4">Voir tous les clients</a></p>
            @else
                <p class="font-bold">Aucun client pour l'instant.</p>
                <p class="text-texte-2">Commencez par créer la fiche de votre premier client.</p>
            @endif
        </div>
    @else
        <p class="text-texte-2" aria-live="polite">{{ $clients->total() }} {{ $clients->total() > 1 ? 'clients' : 'client' }}</p>
        <ul class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
            @foreach ($clients as $client)
                <li>
                    <a href="{{ route('garage.clients.show', $client) }}" class="flex flex-col gap-2 px-5 py-4 hover:bg-section sm:flex-row sm:items-center sm:justify-between">
                        <span class="min-w-0 space-y-0.5">
                            <span class="block font-bold text-marque">{{ $client->nomComplet() }}</span>
                            <span class="block truncate text-texte-2">{{ $client->email }}@if ($client->phone) · {{ $client->phone }}@endif</span>
                            <span class="block text-sm text-texte-3">{{ $client->ref }}@if ($client->city) · {{ $client->city }}@endif</span>
                        </span>
                        <span class="flex shrink-0 flex-wrap items-center gap-2">
                            @if ($client->codeARelancer())
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-refuse-fond px-3 py-1 text-sm font-bold text-refuse"><x-icone nom="bell" class="size-4" /> À relancer</span>
                            @endif
                            <x-statut-client :statut="$client->status" />
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $clients->links() }}
    @endif
</x-layouts.garage>
