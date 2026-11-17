@php($utilisateur = auth('garage')->user())
<x-layouts.garage titre="Accueil">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Bonjour {{ $utilisateur->prenom() }}</h1>
        <p class="text-texte-2">{{ ucfirst(now()->locale('fr_CA')->isoFormat('dddd D MMMM YYYY')) }}</p>
    </div>

    @if ($routeDuJour !== null)
        @include('garage._route-du-jour')
    @endif

    <div class="grid gap-6 md:grid-cols-2">
        @if ($aTraiter !== null)
            @php($total = $aTraiter['rendez_vous'] + $aTraiter['demandes'])
            <a href="{{ route('garage.a-traiter') }}" class="block space-y-3 rounded-2xl border bg-carte p-6 shadow-douce hover:border-marque {{ $total > 0 ? 'border-attente' : 'border-separateur' }}">
                <span class="flex items-center gap-3">
                    <span class="flex size-11 items-center justify-center rounded-xl {{ $total > 0 ? 'bg-attente-fond text-attente' : 'bg-pastille text-marque' }}"><x-icone nom="inbox" /></span>
                    <span class="text-lg font-bold">À traiter</span>
                </span>
                <span class="block text-texte-2">
                    @if ($total === 0)
                        Rien en attente de votre réponse.
                    @else
                        <strong class="text-texte">{{ $aTraiter['rendez_vous'] }}</strong> rendez-vous en attente · <strong class="text-texte">{{ $aTraiter['demandes'] }}</strong> {{ $aTraiter['demandes'] > 1 ? 'demandes' : 'demande' }} du site
                    @endif
                    @if ($aTraiter['propositions'] > 0)<span class="block">{{ $aTraiter['propositions'] }} autre{{ $aTraiter['propositions'] > 1 ? 's' : '' }} date{{ $aTraiter['propositions'] > 1 ? 's' : '' }} proposée{{ $aTraiter['propositions'] > 1 ? 's' : '' }}, en attente du client.</span>@endif
                </span>
                <span class="inline-flex items-center gap-1 font-semibold text-marque">Ouvrir <x-icone nom="chevron-right" class="size-4" /></span>
            </a>
        @endif
        @if ($semaine !== null)
            <section aria-labelledby="titre-semaine" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="titre-semaine" class="flex items-center gap-3 text-lg font-bold">
                        <span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone nom="calendar-days" /></span> Cette semaine
                    </h2>
                    <a href="{{ route('garage.calendrier') }}" class="inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4">Calendrier <x-icone nom="chevron-right" class="size-4" /></a>
                </div>
                <ul class="divide-y divide-separateur">
                    @foreach ($semaine as $j)
                        <li><a href="{{ route('garage.calendrier', ['jour' => $j['jour']->toDateString(), 'vue' => 'jour']) }}" class="flex min-h-11 items-center justify-between gap-3 py-2 hover:bg-section">
                            <span class="font-semibold">{{ ucfirst($j['jour']->copy()->locale('fr_CA')->isoFormat('ddd D')) }}</span>
                            @php($rdv = $j['nombre'] > 0 ? $j['nombre'].' rendez-vous' : null)
                            @php($etat = match (true) {
                                $j['bloque'] === 'entier' => 'bloqué',
                                $j['ferme'] => 'fermé',
                                $j['bloque'] === 'partiel' => 'bloqué en partie',
                                default => null,
                            })
                            <span class="text-right text-texte-2">
                                {{-- Un rendez-vous un jour fermé ou bloqué (permis au garage, D29) ne doit jamais être caché --}}
                                @if ($etat)<span class="{{ $etat !== 'fermé' || $rdv ? 'font-semibold text-refuse' : '' }}">{{ $etat }}</span>@endif{{ $etat && $rdv ? ' · ' : '' }}{{ $rdv ?? ($etat ? '' : 'libre') }}{{ $j['proposees'] > 0 ? ' · '.$j['proposees'].' date'.($j['proposees'] > 1 ? 's' : '').' proposée'.($j['proposees'] > 1 ? 's' : '') : '' }}
                            </span>
                        </a></li>
                    @endforeach
                </ul>
            </section>
        @endif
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
