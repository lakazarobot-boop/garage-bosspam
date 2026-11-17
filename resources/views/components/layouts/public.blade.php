@props(['titre' => null, 'description' => null])
<!DOCTYPE html>
<html lang="fr-CA">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titre ? $titre.' — ' : '' }}{{ reglage('garage.nom') }}</title>
    <meta name="description" content="{{ $description ?: 'Mécanicien à domicile, '.reglage('garage.zone').' : entretien et réparation chez vous ou au travail. Prenez rendez-vous en ligne.' }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-carte focus:px-4 focus:py-2 focus:font-bold focus:text-marque focus:shadow-levee">Aller au contenu</a>

    <header class="sticky top-0 z-40 border-b border-separateur bg-carte/95 backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('accueil') }}" class="flex shrink-0 items-center gap-3 rounded-xl" aria-label="{{ reglage('garage.nom') }}, retour à l'accueil">
                <x-logo taille="h-10 sm:h-12" />
            </a>
            <nav aria-label="Navigation principale" class="flex items-center gap-1 sm:gap-3">
                <a href="{{ route('client.connexion') }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl px-3 font-semibold whitespace-nowrap text-marque hover:bg-pastille">
                    <x-icone nom="log-in" />
                    <span>Mon espace</span>
                </a>
                {{-- Masqué sur téléphone : le bandeau a déjà ce bouton juste en dessous --}}
                <div class="hidden sm:block">
                    <x-bouton href="{{ route('demande') }}">Prendre rendez-vous</x-bouton>
                </div>
            </nav>
        </div>
    </header>

    <main id="contenu">
        {{ $slot }}
    </main>

    <footer class="bg-sombre text-pied-texte">
        <div class="mx-auto grid max-w-6xl gap-10 px-4 py-12 md:grid-cols-3">
            <div class="space-y-3">
                <img src="{{ asset('images/logo-bosspam.webp') }}" alt="Boss PAM inc." class="h-14 w-auto rounded-lg" width="553" height="240">
                <p>Mécanique automobile à domicile, partout dans le {{ reglage('garage.zone') }}.</p>
            </div>
            <nav aria-label="Pied de page" class="space-y-2">
                <p class="font-bold text-white">Le site</p>
                <ul class="space-y-2">
                    <li><a class="text-pied-lien underline-offset-4 hover:underline" href="{{ route('accueil') }}">Accueil</a></li>
                    <li><a class="text-pied-lien underline-offset-4 hover:underline" href="{{ route('demande') }}">Prendre rendez-vous</a></li>
                    <li><a class="text-pied-lien underline-offset-4 hover:underline" href="{{ route('client.activer') }}">J'ai reçu mon code</a></li>
                    <li><a class="text-pied-lien underline-offset-4 hover:underline" href="{{ route('client.connexion') }}">Mon espace</a></li>
                    <li><a class="text-pied-lien underline-offset-4 hover:underline" href="{{ route('confidentialite') }}">Politique de confidentialité</a></li>
                </ul>
            </nav>
            <div class="space-y-2">
                <p class="font-bold text-white">Nous joindre</p>
                <p><a class="inline-flex items-center gap-2 text-pied-lien underline-offset-4 hover:underline" href="tel:{{ reglage('garage.telephone_lien') }}"><x-icone nom="phone" class="size-4" />{{ reglage('garage.telephone') }}</a></p>
                <p><a class="inline-flex items-center gap-2 text-pied-lien underline-offset-4 hover:underline" href="mailto:{{ reglage('garage.courriel') }}"><x-icone nom="mail" class="size-4" />{{ reglage('garage.courriel') }}</a></p>
                <p class="inline-flex items-center gap-2"><x-icone nom="map-pin" class="size-4" />Service mobile — {{ reglage('garage.zone') }}</p>
            </div>
        </div>
        <div class="border-t border-white/10">
            <p class="mx-auto max-w-6xl px-4 py-5 text-sm">© {{ now()->year }} {{ reglage('garage.nom_legal') }} Tous droits réservés.</p>
        </div>
    </footer>

    @livewireScripts
</body>
</html>
