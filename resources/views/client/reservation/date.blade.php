@php
    use App\Support\Format;
    use Illuminate\Support\Carbon;
    $choisi = old('debut', $brouillon['debut'] ?? null);
@endphp
<x-etape-reservation etape="date" :en-modification="$enModification">
    <p class="flex items-start gap-2 text-texte-2"><x-icone nom="map-pin" class="mt-0.5 shrink-0 text-marque" /> {{ $zone }}. {{ $service->name }} : environ {{ Format::duree($service->duration_minutes) }}.</p>

    <section aria-labelledby="titre-jours" class="space-y-3">
        <h2 id="titre-jours" class="text-lg font-bold">Choisissez un jour</h2>
        <ul class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7">
            @foreach ($joursAffiches as $jour)
                @php($d = Carbon::parse($jour))
                @php($nb = count($creneaux[$jour]))
                <li>
                    @if ($nb > 0)
                        <a href="{{ route('client.reservation.etape', ['date', 'jour' => $jour, 'page' => $page]) }}" @if ($jour === $jourChoisi) aria-current="date" @endif
                           class="flex min-h-16 flex-col items-center justify-center rounded-xl border px-2 py-2 text-center {{ $jour === $jourChoisi ? 'border-marque bg-marque text-white' : 'border-separateur bg-carte text-texte hover:border-marque' }}">
                            <span class="font-bold">{{ ucfirst($d->locale('fr_CA')->isoFormat('ddd D MMM')) }}</span>
                            <span class="text-sm">{{ $nb }} {{ $nb > 1 ? 'heures' : 'heure' }}</span>
                        </a>
                    @else
                        <span class="flex min-h-16 flex-col items-center justify-center rounded-xl border border-dashed border-bordure-champ bg-section px-2 py-2 text-center text-texte-3">
                            <span class="font-bold line-through">{{ ucfirst($d->locale('fr_CA')->isoFormat('ddd D MMM')) }}</span>
                            <span class="text-sm">{{ $d->isPast() && ! $d->isToday() ? 'passé' : 'indisponible' }}</span>
                        </span>
                    @endif
                </li>
            @endforeach
        </ul>
        <nav aria-label="Autres semaines" class="flex flex-wrap gap-3">
            @if ($page > 0)
                <x-bouton variante="discret" href="{{ route('client.reservation.etape', ['date', 'page' => $page - 1]) }}" class="px-3"><x-icone nom="chevron-left" /> Deux semaines avant</x-bouton>
            @endif
            @if ($page < $pages - 1)
                <x-bouton variante="discret" href="{{ route('client.reservation.etape', ['date', 'page' => $page + 1]) }}" class="px-3">Deux semaines après <x-icone nom="chevron-right" /></x-bouton>
            @endif
        </nav>
    </section>

    @if ($jourChoisi)
        <form method="POST" action="{{ route('client.reservation.enregistrer', 'date') }}" class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" novalidate>
            @csrf
            <fieldset class="space-y-3">
                <legend class="text-lg font-bold">{{ ucfirst(Format::date(Carbon::parse($jourChoisi))) }} : à quelle heure ?</legend>
                <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                    @foreach ($creneaux[$jourChoisi] as $creneau)
                        @php($valeur = $creneau->format('Y-m-d H:i'))
                        <label class="flex min-h-12 cursor-pointer items-center justify-center rounded-xl border border-separateur font-bold has-[:checked]:border-marque has-[:checked]:bg-marque has-[:checked]:text-white has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-marque">
                            <input type="radio" name="debut" value="{{ $valeur }}" class="sr-only" @checked($choisi === $valeur)>
                            {{ Format::heureRonde($creneau) }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="flex flex-col gap-3 sm:flex-row">
                <x-bouton type="submit">Continuer <x-icone nom="chevron-right" /></x-bouton>
                <x-bouton variante="discret" href="{{ route('client.reservation.etape', 'adresse') }}"><x-icone nom="chevron-left" /> Retour</x-bouton>
            </div>
        </form>
    @else
        <p class="rounded-2xl border border-dashed border-bordure-champ bg-carte p-6 text-center text-texte-2">
            Aucune heure libre sur cette période. Regardez les semaines suivantes, ou appelez le garage au
            <a href="tel:{{ reglage('garage.telephone_lien') }}" class="font-semibold text-marque underline underline-offset-4">{{ reglage('garage.telephone') }}</a>.
        </p>
    @endif
</x-etape-reservation>
