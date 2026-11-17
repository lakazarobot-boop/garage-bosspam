@php
    use App\Support\Format;
    use App\Support\HeuresOuverture;
@endphp
<x-layouts.garage titre="Heures d'ouverture — Paramètres">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Heures d'ouverture</h1>
        <p class="text-texte-2">Les créneaux proposés aux clients tiennent dans ces heures, route comprise. Pour une pause (le dîner), remplissez la deuxième plage.</p>
    </div>
    @include('garage.parametres._onglets')

    @if ($confirmeesLe === null)
        <p class="flex items-start gap-2 rounded-xl bg-attente-fond px-4 py-3 text-attente">
            <x-icone nom="info" class="mt-0.5 shrink-0" />
            <span><strong>Heures provisoires.</strong> Elles reprennent celles de juin (8 h à 18 h, lundi fermé) ; le dimanche est fermé faute d'information.
                Corrigez-les au besoin, puis enregistrez : elles seront alors confirmées.</span>
        </p>
    @else
        <p class="text-texte-3">Confirmées le {{ Format::date(\Illuminate\Support\Carbon::parse($confirmeesLe)) }}.</p>
    @endif

    @error('jours')
        <p role="alert" class="flex items-start gap-2 rounded-xl bg-erreur-fond px-4 py-3 font-semibold text-refuse"><x-icone nom="circle-alert" class="mt-0.5 shrink-0" /> {{ $message }}</p>
    @enderror

    <form method="POST" action="{{ route('garage.parametres.heures.update') }}" class="space-y-4" novalidate>
        @csrf
        @method('PUT')
        @foreach (HeuresOuverture::JOURS as $numero => $nom)
            @php
                $enregistrees = $parJour[$numero];
                $ouvert = filter_var(old("jours.$numero.ouvert", $enregistrees !== [] ? '1' : '0'), FILTER_VALIDATE_BOOLEAN);
                $plages = [];
                for ($i = 0; $i < HeuresOuverture::PLAGES_PAR_JOUR; $i++) {
                    $parDefaut = $enregistrees[$i] ?? ($i === 0 && $enregistrees === [] ? ['08:00', '18:00'] : [null, null]);
                    $plages[$i] = [
                        old("jours.$numero.plages.$i.debut", $parDefaut[0]),
                        old("jours.$numero.plages.$i.fin", $parDefaut[1]),
                    ];
                }
                $erreur = $errors->first("jours.$numero");
            @endphp
            <fieldset x-data="{ ouvert: {{ $ouvert ? 'true' : 'false' }} }"
                      class="rounded-2xl border bg-carte p-5 shadow-douce {{ $erreur ? 'border-erreur' : 'border-separateur' }}"
                      @if ($erreur) aria-describedby="erreur-jour-{{ $numero }}" @endif>
                <legend class="sr-only">{{ ucfirst($nom) }}</legend>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-lg font-bold" aria-hidden="true">{{ ucfirst($nom) }}</h2>
                    <label class="inline-flex min-h-11 items-center gap-3 font-semibold">
                        <input type="hidden" name="jours[{{ $numero }}][ouvert]" value="0">
                        <input type="checkbox" name="jours[{{ $numero }}][ouvert]" value="1" class="size-5 accent-marque" x-model="ouvert" @checked($ouvert)>
                        Ouvert le {{ $nom }}
                    </label>
                </div>
                <p x-show="!ouvert" class="mt-2 text-texte-3" @if ($ouvert) x-cloak @endif>Fermé : aucun rendez-vous ce jour-là.</p>
                <div x-show="ouvert" class="mt-4 grid gap-4 sm:grid-cols-2" @unless ($ouvert) x-cloak @endunless>
                    @foreach ($plages as $i => [$debut, $fin])
                        <div class="space-y-2">
                            <p class="font-semibold">{{ $i === 0 ? 'Plage d\'ouverture' : 'Après une pause' }} @if ($i > 0)<span class="font-normal text-texte-3">(facultatif)</span>@endif</p>
                            <div class="flex items-center gap-2">
                                <label for="heure-{{ $numero }}-{{ $i }}-debut" class="sr-only">{{ ucfirst($nom) }}, {{ $i === 0 ? 'ouverture' : 'reprise après la pause' }}</label>
                                <input id="heure-{{ $numero }}-{{ $i }}-debut" type="time" step="900" name="jours[{{ $numero }}][plages][{{ $i }}][debut]" value="{{ $debut }}"
                                       class="block min-h-12 w-full rounded-xl border border-bordure-champ bg-carte px-3">
                                <span aria-hidden="true">à</span>
                                <label for="heure-{{ $numero }}-{{ $i }}-fin" class="sr-only">{{ ucfirst($nom) }}, {{ $i === 0 ? 'fermeture ou début de la pause' : 'fermeture' }}</label>
                                <input id="heure-{{ $numero }}-{{ $i }}-fin" type="time" step="900" name="jours[{{ $numero }}][plages][{{ $i }}][fin]" value="{{ $fin }}"
                                       class="block min-h-12 w-full rounded-xl border border-bordure-champ bg-carte px-3">
                            </div>
                        </div>
                    @endforeach
                </div>
                @if ($erreur)
                    <p id="erreur-jour-{{ $numero }}" class="mt-3 flex items-start gap-1.5 text-sm font-semibold text-erreur"><x-icone nom="circle-alert" class="mt-0.5 size-4 shrink-0" /> {{ $erreur }}</p>
                @endif
            </fieldset>
        @endforeach
        <div class="pt-4">
            <x-bouton type="submit"><x-icone nom="check" /> {{ $confirmeesLe === null ? 'Confirmer ces heures' : 'Enregistrer' }}</x-bouton>
        </div>
    </form>
</x-layouts.garage>
