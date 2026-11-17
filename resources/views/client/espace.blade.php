@php($client = auth('client')->user())
<x-layouts.client titre="Tableau de bord">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Bonjour {{ $client->first_name }}</h1>
        <p class="text-texte-2">Bienvenue dans votre espace client {{ reglage('garage.nom') }}.</p>
    </div>

    <div class="grid gap-6 md:grid-cols-3">
        @foreach ([
            ['calendar-check', 'Mes rendez-vous', 'Prendre un rendez-vous, le modifier jusqu\'à 48 h avant, accepter une proposition du garage.'],
            ['car', 'Mes véhicules', 'Kilométrage, vidange, pneus, photos et notes : l\'état d\'entretien de chaque véhicule.'],
            ['user-round', 'Mon profil', 'Coordonnées, adresse d\'intervention, mot de passe et vos données.'],
        ] as [$icone, $titre, $texte])
            <article class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
                <div class="flex items-center gap-3">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone :nom="$icone" /></span>
                    <h2 class="text-lg font-bold">{{ $titre }}</h2>
                </div>
                <p class="text-texte-2">{{ $texte }}</p>
                <p class="text-sm font-semibold text-attente">Bientôt disponible</p>
            </article>
        @endforeach
    </div>

    <section aria-labelledby="titre-dossier" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-dossier" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="clipboard-list" class="text-marque" /> Votre dossier au garage</h2>
        <dl class="grid gap-4 sm:grid-cols-2">
            <div><dt class="text-sm font-semibold text-texte-3">Nom</dt><dd class="font-semibold">{{ $client->nomComplet() }}</dd></div>
            <div><dt class="text-sm font-semibold text-texte-3">Courriel</dt><dd class="font-semibold break-all">{{ $client->email }}</dd></div>
            <div><dt class="text-sm font-semibold text-texte-3">Téléphone</dt><dd class="font-semibold">{{ $client->phone ?: 'non renseigné' }}</dd></div>
            <div><dt class="text-sm font-semibold text-texte-3">Adresse d'intervention</dt>
                <dd class="font-semibold">@if ($client->address_line){{ $client->address_line }}, {{ trim($client->city.' '.$client->postal_code) }}@else non renseignée @endif</dd></div>
        </dl>
        <p class="text-texte-2">Une information à corriger ? Appelez le garage au <a href="tel:{{ reglage('garage.telephone_lien') }}" class="font-semibold text-marque underline underline-offset-4">{{ reglage('garage.telephone') }}</a>. Vous pourrez bientôt la modifier vous-même.</p>
    </section>
</x-layouts.client>
