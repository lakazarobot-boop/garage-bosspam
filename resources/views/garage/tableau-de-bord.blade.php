@php($utilisateur = auth('garage')->user())
<x-layouts.garage titre="Accueil">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Bonjour {{ $utilisateur->prenom() }}</h1>
        <p class="text-texte-2">{{ ucfirst(now()->locale('fr_CA')->isoFormat('dddd D MMMM YYYY')) }}</p>
    </div>

    <div class="grid gap-6 md:grid-cols-2">
        @foreach ([
            ['route', 'La route du jour', 'Vos rendez-vous d\'aujourd\'hui dans l\'ordre, avec l\'adresse et l\'itinéraire.', 4],
            ['inbox', 'À traiter', 'Demandes de visiteurs, rendez-vous en attente, modifications des clients.', 4],
            ['calendar-days', 'Cette semaine', 'Le résumé de votre semaine et les créneaux libres.', 5],
        ] as [$icone, $titre, $texte, $etape])
            <article class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
                <div class="flex items-center gap-3">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone :nom="$icone" /></span>
                    <h2 class="text-lg font-bold">{{ $titre }}</h2>
                </div>
                <p class="text-texte-2">{{ $texte }}</p>
                <p class="text-sm font-semibold text-attente">Arrive à l'étape {{ $etape }}</p>
            </article>
        @endforeach
    </div>

    @if ($aRegler !== [])
        <section class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-labelledby="titre-a-regler">
            <div class="flex items-center gap-3">
                <span class="flex size-11 items-center justify-center rounded-xl bg-attente-fond text-attente"><x-icone nom="settings" /></span>
                <h2 id="titre-a-regler" class="text-lg font-bold">Avant d'ouvrir les réservations</h2>
            </div>
            <ul class="space-y-3">
                @foreach ($aRegler as $point)
                    <li class="flex flex-wrap items-start justify-between gap-3 rounded-xl bg-section px-4 py-3">
                        <span class="flex items-start gap-2"><x-icone :nom="$point['icone']" class="mt-0.5 shrink-0 text-attente" /> {{ $point['texte'] }}</span>
                        <a href="{{ route($point['route']) }}" class="inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4">{{ $point['lien'] }} <x-icone nom="chevron-right" class="size-4" /></a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($codes !== null)
        <section class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-labelledby="titre-codes">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone nom="key-round" /></span>
                    <h2 id="titre-codes" class="text-lg font-bold">Codes non utilisés</h2>
                </div>
                <x-bouton variante="secondaire" href="{{ route('garage.clients.create') }}" class="px-4"><x-icone nom="user-plus" /> Nouveau client</x-bouton>
            </div>
            @if ($codes['total'] === 0)
                <p class="text-texte-2">Tous vos clients ont activé leur compte.</p>
            @else
                <p class="text-texte-2">
                    <strong class="text-texte">{{ $codes['total'] }}</strong> {{ $codes['total'] > 1 ? 'clients n\'ont' : 'client n\'a' }} pas encore activé {{ $codes['total'] > 1 ? 'leur' : 'son' }} compte{{ $codes['a_relancer'] > 0 ? ',' : '.' }}
                    @if ($codes['a_relancer'] > 0)
                        dont <strong class="text-refuse">{{ $codes['a_relancer'] }} depuis plus de {{ \App\Models\Client::JOURS_AVANT_RELANCE }} jours</strong> : pensez à {{ $codes['a_relancer'] > 1 ? 'les' : 'le' }} relancer.
                    @endif
                </p>
                <ul class="divide-y divide-separateur rounded-xl border border-separateur">
                    @foreach ($codes['plus_anciens'] as $client)
                        <li>
                            <a href="{{ route('garage.clients.show', $client) }}" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-section">
                                <span class="font-semibold text-marque">{{ $client->nomComplet() }}</span>
                                <span class="text-sm {{ $client->codeARelancer() ? 'font-bold text-refuse' : 'text-texte-3' }}">code créé le {{ \App\Support\Format::dateCourte($client->access_code_generated_at) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <p><a href="{{ route('garage.clients', ['statut' => 'invite']) }}" class="inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4">Voir tous les comptes en attente <x-icone nom="chevron-right" class="size-4" /></a></p>
            @endif
        </section>
    @endif

    <section class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-labelledby="titre-droits">
        <div class="flex items-center gap-3">
            <span class="flex size-11 items-center justify-center rounded-xl bg-confirme-fond text-confirme"><x-icone nom="badge-check" /></span>
            <h2 id="titre-droits" class="text-lg font-bold">Vos droits dans le tableau de bord</h2>
        </div>
        @if ($utilisateur->estProprietaire())
            <p class="text-texte-2">Propriétaire : vous avez tous les droits, y compris la gestion des employés et le journal d'activité.</p>
        @endif
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach (\App\Enums\Permission::cases() as $permission)
                @php($accorde = $utilisateur->aLeDroit($permission))
                <li class="flex items-start gap-3 rounded-xl px-3 py-2 {{ $accorde ? 'bg-confirme-fond text-confirme' : 'bg-termine-fond text-termine' }}">
                    <x-icone :nom="$accorde ? 'circle-check' : 'lock'" class="mt-0.5" />
                    <span>
                        <span class="block font-bold">{{ $permission->libelle() }} — {{ $accorde ? 'accordé' : 'non accordé' }}</span>
                        <span class="block text-sm">{{ $permission->description() }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    </section>
</x-layouts.garage>
