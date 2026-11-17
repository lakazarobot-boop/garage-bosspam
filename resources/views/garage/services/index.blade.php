@php
    use App\Enums\ModeConfirmation;
    use App\Support\Format;
    $sansPrix = $services->where('is_active', true)->filter(fn ($s) => $s->prixPourClient() === null)->count();
    $dernier = $services->count() - 1;
@endphp
<x-layouts.garage titre="Services">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <h1 class="text-3xl font-extrabold">Services</h1>
            <p class="text-texte-2">Prix, durées et confirmation de chaque service. L'ordre de la liste est celui que verront vos clients.</p>
        </div>
        <x-bouton href="{{ route('garage.services.create') }}"><x-icone nom="plus" /> Nouveau service</x-bouton>
    </div>

    @if ($sansPrix > 0)
        <p class="flex items-start gap-2 rounded-xl bg-attente-fond px-4 py-3 text-attente">
            <x-icone nom="info" class="mt-0.5 shrink-0" />
            <span><strong>{{ $sansPrix }} {{ $sansPrix > 1 ? 'services actifs n\'affichent' : 'service actif n\'affiche' }} aucun prix</strong> aux clients.
                Les services de départ arrivent ainsi, avec une durée provisoire : ouvrez chacun pour régler son prix, sa durée et son affichage.</span>
        </p>
    @endif

    <ol class="space-y-4">
        @foreach ($services as $rang => $service)
            <li id="service-{{ $service->slug }}" class="scroll-mt-24 rounded-2xl border border-separateur p-5 shadow-douce {{ $service->is_active ? 'bg-carte' : 'bg-section' }}">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 space-y-2">
                        <h2 class="text-lg font-bold">{{ $service->name }}</h2>
                        <p class="flex flex-wrap gap-2">
                            @if (! $service->is_active)
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-termine-fond px-3 py-1 text-sm font-bold text-termine"><x-icone nom="circle-pause" class="size-4" /> Désactivé</span>
                            @elseif ($service->estSuspendu())
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-attente-fond px-3 py-1 text-sm font-bold text-attente"><x-icone nom="snowflake" class="size-4" /> Suspendu jusqu'au {{ Format::dateCourte($service->suspended_until) }} inclus</span>
                            @else
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-confirme-fond px-3 py-1 text-sm font-bold text-confirme"><x-icone nom="circle-check" class="size-4" /> Proposé aux clients</span>
                            @endif
                            <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-bold {{ $service->approval_mode === ModeConfirmation::Manuelle ? 'bg-proposition-fond text-proposition' : 'bg-section text-texte' }}">
                                <x-icone :nom="$service->approval_mode === ModeConfirmation::Manuelle ? 'hourglass' : 'calendar-check'" class="size-4" /> {{ $service->approval_mode->libelle() }}
                            </span>
                        </p>
                        <dl class="grid gap-x-6 gap-y-1 text-texte-2 sm:grid-cols-[auto_1fr]">
                            <dt class="font-semibold text-texte">Durée</dt>
                            <dd>{{ Format::duree($service->duration_minutes) }}, puis {{ $service->buffer_minutes ? Format::duree($service->buffer_minutes).' de route' : 'aucun temps de route' }}</dd>
                            <dt class="font-semibold text-texte">Prix</dt>
                            <dd>{{ $service->prixInterne() }}</dd>
                            <dt class="font-semibold text-texte">Le client voit</dt>
                            <dd>{{ $service->prixPourClient() ? '« '.$service->prixPourClient().' »' : 'aucun prix' }}</dd>
                        </dl>
                    </div>
                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                        <x-bouton variante="secondaire" href="{{ route('garage.services.edit', $service) }}" class="px-4"><x-icone nom="pencil" /> Modifier</x-bouton>
                        @if ($rang > 0)
                            <form method="POST" action="{{ route('garage.services.deplacer', [$service, 'monter']) }}">
                                @csrf
                                <button type="submit" class="inline-flex size-12 items-center justify-center rounded-xl text-marque hover:bg-pastille" aria-label="Monter « {{ $service->name }} » d'un rang">
                                    <x-icone nom="arrow-up" />
                                </button>
                            </form>
                        @endif
                        @if ($rang < $dernier)
                            <form method="POST" action="{{ route('garage.services.deplacer', [$service, 'descendre']) }}">
                                @csrf
                                <button type="submit" class="inline-flex size-12 items-center justify-center rounded-xl text-marque hover:bg-pastille" aria-label="Descendre « {{ $service->name }} » d'un rang">
                                    <x-icone nom="arrow-down" />
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </li>
        @endforeach
    </ol>
</x-layouts.garage>
