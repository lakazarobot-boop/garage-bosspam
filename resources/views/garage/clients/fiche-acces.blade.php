{{-- Fiche imprimable remise au client (cahier M3) : une page, sans menu, lisible en noir et blanc. --}}
<!DOCTYPE html>
<html lang="fr-CA">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Accès à votre espace client — {{ reglage('garage.nom') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page { margin: 18mm; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        @media print { .ne-pas-imprimer { display: none !important; } body { background: #fff; } }
    </style>
</head>
<body class="bg-section">
    <div class="ne-pas-imprimer sticky top-0 flex flex-wrap items-center justify-between gap-3 border-b border-separateur bg-carte px-4 py-3">
        <a href="{{ route('garage.clients.show', $client) }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Retour à la fiche</a>
        <x-bouton x-data x-on:click="window.print()"><x-icone nom="printer" /> Imprimer</x-bouton>
    </div>

    <main class="mx-auto my-8 max-w-2xl space-y-8 bg-carte p-8 sm:rounded-3xl sm:shadow-levee print:my-0 print:p-0 print:shadow-none">
        <header class="flex items-center justify-between gap-4 border-b-2 border-texte pb-5">
            <x-logo taille="h-14" />
            <p class="text-right leading-tight">
                <span class="block font-bold">{{ reglage('garage.nom') }}</span>
                <span class="block">{{ reglage('garage.telephone') }}</span>
            </p>
        </header>

        <div class="space-y-2">
            <h1 class="text-3xl font-extrabold">Votre espace client</h1>
            <p class="text-lg">Bonjour {{ $client->first_name }}, voici votre code pour activer votre compte en ligne.</p>
        </div>

        <div class="rounded-2xl border-2 border-dashed border-texte p-6 text-center">
            <p class="font-semibold">Votre code d'activation</p>
            <p class="mt-2 font-mono text-4xl font-extrabold tracking-widest sm:text-5xl">{{ $code }}</p>
            <p class="mt-2 text-sm">Il ne sert qu'une fois. Gardez-le pour vous.</p>
        </div>

        <ol class="space-y-4 text-lg">
            <li class="flex gap-4"><span class="flex size-9 shrink-0 items-center justify-center rounded-full border-2 border-texte font-bold">1</span>
                <span>Allez sur <strong class="break-all">{{ route('client.activer') }}</strong></span></li>
            <li class="flex gap-4"><span class="flex size-9 shrink-0 items-center justify-center rounded-full border-2 border-texte font-bold">2</span>
                <span>Entrez le code ci-dessus, puis confirmez votre courriel.</span></li>
            <li class="flex gap-4"><span class="flex size-9 shrink-0 items-center justify-center rounded-full border-2 border-texte font-bold">3</span>
                <span>Choisissez votre mot de passe. Vous pourrez ensuite suivre vos véhicules et prendre vos rendez-vous.</span></li>
        </ol>

        <p class="border-t border-separateur pt-5">Une question ? Appelez-nous au <strong>{{ reglage('garage.telephone') }}</strong>.</p>
    </main>
</body>
</html>
