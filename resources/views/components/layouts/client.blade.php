@props(['titre' => null])
@php($client = auth('client')->user())
<!DOCTYPE html>
<html lang="fr-CA">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $titre ? $titre.' — ' : '' }}Mon espace — {{ reglage('garage.nom') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="flex min-h-screen flex-col">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-carte focus:px-4 focus:py-2 focus:font-bold focus:text-marque">Aller au contenu</a>

    <header class="sticky top-0 z-40 border-b border-separateur bg-carte">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('client.espace') }}" aria-label="Mon espace, tableau de bord"><x-logo taille="h-9 sm:h-10" /></a>
            <div class="flex items-center gap-1 sm:gap-3">
                <p class="hidden font-semibold sm:block">{{ $client->first_name }}</p>
                <form method="POST" action="{{ route('client.deconnexion') }}">
                    @csrf
                    <x-bouton type="submit" variante="discret" class="px-3"><x-icone nom="log-out" /> Se déconnecter</x-bouton>
                </form>
            </div>
        </div>
    </header>

    <main id="contenu" class="flex-1 px-4 py-8 sm:py-10">
        <div class="mx-auto max-w-5xl space-y-8">
            <x-flash />
            {{ $slot }}
        </div>
    </main>

    <footer class="border-t border-separateur bg-carte">
        <div class="mx-auto flex max-w-5xl flex-col gap-2 px-4 py-6 text-texte-2 sm:flex-row sm:items-center sm:justify-between">
            <p>{{ reglage('garage.nom') }} · <a href="tel:{{ reglage('garage.telephone_lien') }}" class="font-semibold text-marque underline underline-offset-4">{{ reglage('garage.telephone') }}</a></p>
            <p class="flex gap-4">
                <a href="{{ route('accueil') }}" class="font-semibold text-marque underline underline-offset-4">Accueil du site</a>
                <a href="{{ route('confidentialite') }}" class="font-semibold text-marque underline underline-offset-4">Confidentialité</a>
            </p>
        </div>
    </footer>

    @livewireScripts
</body>
</html>
