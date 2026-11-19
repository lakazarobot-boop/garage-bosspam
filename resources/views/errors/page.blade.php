{{-- Pages d'erreur en français (loi 96), autonomes : elles ne dépendent ni de la session ni d'un gabarit. --}}
<!DOCTYPE html>
<html lang="fr-CA">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titre }} — {{ reglage('garage.nom') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-fond px-4 py-12">
    <main class="w-full max-w-lg space-y-6 rounded-3xl border border-separateur bg-carte p-8 text-center shadow-levee">
        <x-logo taille="h-14" />
        <p class="text-sm font-bold tracking-wide text-texte-3 uppercase">Erreur {{ $code }}</p>
        <h1 class="text-3xl font-extrabold">{{ $titre }}</h1>
        <p class="text-lg text-texte-2">{{ $texte }}</p>
        <div class="flex flex-col justify-center gap-3 sm:flex-row">
            <x-bouton href="{{ url('/') }}">Retour à l'accueil</x-bouton>
            <x-bouton variante="secondaire" href="tel:{{ reglage('garage.telephone_lien') }}"><x-icone nom="phone" /> {{ reglage('garage.telephone') }}</x-bouton>
        </div>
    </main>
</body>
</html>
