<x-layouts.garage titre="Journal d'activité">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Journal d'activité</h1>
        <p class="text-texte-2">Qui a fait quoi, et quand. Gardé 12 mois, puis effacé. Pour les clients et l'équipe, il note les champs modifiés, jamais leur contenu ; pour les services et les réglages, il garde aussi les valeurs (prix, durées, heures).</p>
    </div>

    <form method="GET" action="{{ route('garage.journal') }}" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
        <div class="space-y-1.5">
            <label for="filtre-categorie" class="block font-semibold">Type d'action</label>
            <select id="filtre-categorie" name="categorie" class="block min-h-12 w-full rounded-xl border border-bordure-champ bg-carte px-4">
                <option value="">Toutes</option>
                @foreach ($categories as $valeur => $libelle)
                    <option value="{{ $valeur }}" @selected($categorie === $valeur)>{{ $libelle }}</option>
                @endforeach
            </select>
        </div>
        <div class="space-y-1.5">
            <label for="filtre-personne" class="block font-semibold">Fait par</label>
            <select id="filtre-personne" name="personne" class="block min-h-12 w-full rounded-xl border border-bordure-champ bg-carte px-4">
                <option value="">Tout le monde</option>
                @foreach ($personnes as $p)
                    <option value="{{ $p->ref }}" @selected($personne?->is($p))>{{ $p->name }}</option>
                @endforeach
            </select>
        </div>
        <x-bouton type="submit" variante="secondaire"><x-icone nom="search" /> Filtrer</x-bouton>
    </form>

    <section class="rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-label="Entrées du journal">
        @include('garage.journal._liste', ['entrees' => $entrees, 'avecSujet' => true])
    </section>
    {{ $entrees->links() }}
</x-layouts.garage>
