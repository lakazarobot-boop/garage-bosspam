@props(['titre' => null])
@php($utilisateur = auth('garage')->user())
@php($menu = \App\Support\NavigationGarage::pour($utilisateur))
<!DOCTYPE html>
<html lang="fr-CA">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $titre ? $titre.' — ' : '' }}Tableau de bord — {{ reglage('garage.nom') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen" x-data="{ menuOuvert: false }">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-carte focus:px-4 focus:py-2 focus:font-bold focus:text-marque">Aller au contenu</a>

    {{-- Barre du haut sur téléphone --}}
    <header class="sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-separateur bg-carte px-4 py-3 lg:hidden">
        <a href="{{ route('garage.tableau-de-bord') }}" aria-label="Accueil du tableau de bord"><x-logo taille="h-10" /></a>
        <button type="button" class="inline-flex min-h-11 items-center gap-2 rounded-xl px-3 font-semibold text-marque hover:bg-pastille"
                x-on:click="menuOuvert = true" aria-controls="menu-garage" x-bind:aria-expanded="menuOuvert.toString()">
            <x-icone nom="menu" /> Menu
        </button>
    </header>

    <div class="lg:flex">
        {{-- Voile derrière le menu sur téléphone --}}
        <div x-cloak x-show="menuOuvert" x-on:click="menuOuvert = false" class="fixed inset-0 z-40 bg-sombre/50 lg:hidden"></div>

        <aside id="menu-garage"
               class="fixed inset-y-0 left-0 z-50 flex w-72 -translate-x-full flex-col border-r border-separateur bg-carte transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
               x-bind:class="{ 'translate-x-0': menuOuvert, '-translate-x-full': !menuOuvert }"
               x-on:keydown.escape.window="menuOuvert = false">
            <div class="flex items-center justify-between gap-3 border-b border-separateur px-5 py-4">
                <a href="{{ route('garage.tableau-de-bord') }}" aria-label="Accueil du tableau de bord"><x-logo taille="h-11" /></a>
                <button type="button" class="inline-flex size-11 items-center justify-center rounded-xl text-texte-2 hover:bg-section lg:hidden"
                        x-on:click="menuOuvert = false" aria-label="Fermer le menu">
                    <x-icone nom="x" />
                </button>
            </div>

            <nav aria-label="Tableau de bord" class="flex-1 space-y-1 overflow-y-auto p-3">
                @foreach ($menu as $element)
                    @php($actif = request()->routeIs($element['route'], $element['route'].'.*'))
                    <a href="{{ route($element['route']) }}"
                       @if ($actif) aria-current="page" @endif
                       class="flex min-h-11 items-center gap-3 rounded-xl px-3 font-semibold {{ $actif ? 'bg-pastille text-marque' : 'text-texte-2 hover:bg-section hover:text-texte' }}">
                        <x-icone :nom="$element['icone']" />
                        {{ $element['libelle'] }}
                        @if ($element['route'] === 'garage.avis' && ($nonLus = $utilisateur->avisVisibles()->whereNull('read_at')->count()) > 0)
                            <span class="ml-auto rounded-full bg-marque px-2 text-sm font-bold text-white">{{ $nonLus }}<span class="sr-only"> non {{ $nonLus > 1 ? 'lus' : 'lu' }}</span></span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <div class="space-y-3 border-t border-separateur p-4">
                <div class="leading-tight">
                    <p class="font-bold">{{ $utilisateur->name }}</p>
                    <p class="text-sm text-texte-3">{{ $utilisateur->role->libelle() }}</p>
                </div>
                <form method="POST" action="{{ route('garage.deconnexion') }}">
                    @csrf
                    <x-bouton type="submit" variante="discret" class="w-full justify-start px-3">
                        <x-icone nom="log-out" /> Se déconnecter
                    </x-bouton>
                </form>
            </div>
        </aside>

        <main id="contenu" class="min-w-0 flex-1 px-4 py-8 sm:px-8 lg:py-10">
            <div class="mx-auto max-w-5xl space-y-8">
                <x-flash />
                @php($toutesErreurs = collect($errors->getBags())->flatMap(fn ($sac) => $sac->all())->unique()->values())
                @if ($toutesErreurs->isNotEmpty())
                    {{-- Résumé : une erreur ne doit jamais rester muette, même sous un champ masqué (revue Pat, étape 2),
                         ni dans un sac d'erreurs nommé (terminer, refus, annulation : revue Pat, étape 4, P13). --}}
                    <div role="alert" class="space-y-1 rounded-xl bg-erreur-fond px-4 py-3 text-refuse">
                        <p class="flex items-start gap-2 font-bold"><x-icone nom="circle-alert" class="mt-0.5 shrink-0" /> Rien n'a été enregistré : {{ $toutesErreurs->count() > 1 ? 'corrigez ces points' : 'corrigez ce point' }}.</p>
                        <ul class="list-disc space-y-0.5 pl-12">
                            @foreach ($toutesErreurs as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                {{ $slot }}
            </div>
        </main>
    </div>

    @livewireScripts
</body>
</html>
