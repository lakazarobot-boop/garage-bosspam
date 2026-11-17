{{-- Loi 25 : « Mes données », version lisible et imprimable (la même chose que le fichier JSON). --}}
@php
    $lisible = fn ($valeur, string $champ = '') => match (true) {
        $valeur === null || $valeur === '' => '—',
        is_bool($valeur) => $valeur ? 'oui' : 'non',
        is_int($valeur) && str_ends_with($champ, '_cents') => \App\Support\Format::montant($valeur),
        default => (string) $valeur,
    };
    $libelle = fn (string $cle) => \App\Support\DonneesClient::libelle($cle);
@endphp
<x-layouts.client titre="Mes données">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <h1 class="text-3xl font-extrabold">Mes données</h1>
            <p class="text-texte-2">Ce que {{ $donnees['export']['garage'] }} garde sur vous, au {{ $donnees['export']['genere_le'] }}.</p>
        </div>
        <div class="flex gap-3 print:hidden">
            <x-bouton variante="secondaire" x-data x-on:click="window.print()" class="px-4"><x-icone nom="printer" /> Imprimer</x-bouton>
            <x-bouton variante="secondaire" href="{{ route('client.donnees.json') }}" class="px-4"><x-icone nom="arrow-down" /> JSON</x-bouton>
        </div>
    </div>

    @foreach (['profil' => 'Profil', 'consentements' => 'Consentements'] as $cle => $titre)
        <section aria-labelledby="titre-{{ $cle }}" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-{{ $cle }}" class="text-lg font-bold">{{ $titre }}</h2>
            <dl class="grid gap-x-6 gap-y-2 sm:grid-cols-2">
                @foreach (\Illuminate\Support\Arr::dot($donnees[$cle]) as $champ => $valeur)
                    <div><dt class="text-sm font-semibold text-texte-3">{{ $libelle($champ) }}</dt><dd class="break-words">{{ $lisible($valeur, $champ) }}</dd></div>
                @endforeach
            </dl>
        </section>
    @endforeach

    @foreach (['vehicules' => 'Véhicules', 'rendez_vous' => 'Rendez-vous', 'demandes_envoyees_depuis_le_site' => 'Demandes envoyées depuis le site'] as $cle => $titre)
        <section aria-labelledby="titre-{{ $cle }}" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-{{ $cle }}" class="text-lg font-bold">{{ $titre }} <span class="font-normal text-texte-3">({{ count($donnees[$cle]) }})</span></h2>
            @forelse ($donnees[$cle] as $element)
                <dl class="grid gap-x-6 gap-y-2 border-t border-separateur pt-3 sm:grid-cols-2">
                    @foreach (\Illuminate\Support\Arr::dot($element) as $champ => $valeur)
                        @continue(is_array($valeur))
                        <div><dt class="text-sm font-semibold text-texte-3">{{ $libelle($champ) }}</dt><dd class="break-words">{{ $lisible($valeur, $champ) }}</dd></div>
                    @endforeach
                </dl>
            @empty
                <p class="text-texte-2">Aucun.</p>
            @endforelse
        </section>
    @endforeach

    <p class="text-texte-2">Une question, une correction ? Écrivez au responsable de la protection des renseignements : voir la <a href="{{ route('confidentialite') }}" class="font-semibold text-marque underline underline-offset-4">politique de confidentialité</a>.</p>
</x-layouts.client>
