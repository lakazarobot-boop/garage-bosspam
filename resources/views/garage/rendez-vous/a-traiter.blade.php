@php use App\Support\Format; @endphp
<x-layouts.garage titre="À traiter">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <h1 class="text-3xl font-extrabold">À traiter</h1>
            <p class="text-texte-2">Les rendez-vous qui attendent votre réponse, les autres dates proposées et les demandes du site.</p>
        </div>
        <x-bouton href="{{ route('garage.rendez-vous.create') }}"><x-icone nom="plus" /> Nouveau rendez-vous</x-bouton>
    </div>

    <section aria-labelledby="titre-attente" class="space-y-3">
        <h2 id="titre-attente" class="text-xl font-bold">Rendez-vous en attente <span class="font-normal text-texte-3">({{ $enAttente->count() }})</span></h2>
        @if ($enAttente->isEmpty())
            <p class="rounded-2xl border border-dashed border-bordure-champ bg-carte p-6 text-center text-texte-2">Rien en attente : tout est traité.</p>
        @else
            <ul class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
                @foreach ($enAttente as $rdv)
                    <li class="sm:flex sm:items-center">
                        <div class="min-w-0 flex-1">@include('garage.rendez-vous._ligne', ['rdv' => $rdv, 'note' => $rdv->raisonATraiter()])</div>
                        @unless ($rdv->starts_at->isPast())
                            <form method="POST" action="{{ route('garage.rendez-vous.accepter', $rdv) }}" class="px-5 pb-4 sm:py-4 sm:pl-0">
                                @csrf
                                <input type="hidden" name="version" value="{{ $rdv->empreinte() }}">
                                <x-bouton type="submit" variante="secondaire" class="w-full px-4 sm:w-auto" aria-label="Accepter le rendez-vous {{ $rdv->ref }}"><x-icone nom="check" /> Accepter</x-bouton>
                            </form>
                        @endunless
                    </li>
                @endforeach
            </ul>
            <p class="text-texte-2">Pour refuser, déplacer ou proposer une autre date, ouvrez le rendez-vous.</p>
        @endif
    </section>

    @if ($propositions->isNotEmpty())
        <section aria-labelledby="titre-propositions" class="space-y-3">
            <h2 id="titre-propositions" class="text-xl font-bold">Autres dates proposées, en attente du client <span class="font-normal text-texte-3">({{ $propositions->count() }})</span></h2>
            <ul class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
                @foreach ($propositions as $rdv)
                    @php($p = $rdv->propositionEnAttente)
                    <li>@include('garage.rendez-vous._ligne', ['rdv' => $rdv, 'note' => $p
                        ? ($p->starts_at->isPast() ? 'Proposé : '.Format::dateCourte($p->starts_at).', '.Format::heureRonde($p->starts_at).' — passée sans réponse' : 'Proposé : '.Format::date($p->starts_at).', '.Format::heureRonde($p->starts_at))
                        : null])</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section aria-labelledby="titre-demandes" class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="titre-demandes" class="text-xl font-bold">Demandes du site <span class="font-normal text-texte-3">({{ $nombreDemandes }})</span></h2>
            @if ($nombreDemandes > $demandes->count())
                <a href="{{ route('garage.demandes') }}" class="inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4">Toutes les demandes <x-icone nom="chevron-right" class="size-4" /></a>
            @endif
        </div>
        @if ($demandes->isEmpty())
            <p class="rounded-2xl border border-dashed border-bordure-champ bg-carte p-6 text-center text-texte-2">Aucune nouvelle demande.</p>
        @else
            <ul class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
                @foreach ($demandes as $demande)
                    <li><a href="{{ route('garage.demandes.show', $demande) }}" class="flex flex-col gap-1 px-5 py-4 hover:bg-section">
                        <span class="font-bold text-marque">{{ $demande->nomComplet() }} <span class="font-normal text-texte-3">· {{ $demande->ref }}</span></span>
                        <span class="text-texte-2">{{ $demande->service?->name ?? 'Soumission' }} · {{ $demande->city }} · reçue le {{ Format::dateHeure($demande->created_at) }}</span>
                    </a></li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.garage>
