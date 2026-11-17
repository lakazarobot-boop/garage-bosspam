@php
    use App\Support\Format;
    use App\Support\Montant;
    use App\Support\Taux;
    $r = $reglages;
    $taxesActives = filter_var(old('taxes_actives', $r['taxes.actives'] ? '1' : '0'), FILTER_VALIDATE_BOOLEAN);
    $test = session('zone_test');
@endphp
<x-layouts.garage titre="Frais et taxes — Paramètres">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Frais et taxes</h1>
        <p class="text-texte-2">Ce qui s'ajoute au prix d'un service dans l'estimation que voit le client. Rien n'est payé en ligne.</p>
    </div>
    @include('garage.parametres._onglets')

    <form method="POST" action="{{ route('garage.parametres.frais.update') }}" class="space-y-8" novalidate x-data="{ taxes: {{ $taxesActives ? 'true' : 'false' }} }">
        @csrf
        @method('PUT')
        <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-describedby="aide-deplacement">
            <legend class="sr-only">Frais de déplacement</legend>
            <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="map-pin" class="text-marque" /> Frais de déplacement</h2>
            <p id="aide-deplacement" class="text-texte-2">
                Sur l'île de Montréal (codes postaux commençant par H1 à H5, H8 ou H9), le déplacement est <strong class="text-texte">toujours gratuit</strong>.
                Hors de l'île (Laval, Longueuil, la Rive-Nord…), ces frais s'ajoutent à l'estimation.
            </p>
            <div class="max-w-xs">
                <x-champ nom="frais_hors_ile" libelle="Frais hors de l'île, en dollars" :valeur="Montant::versSaisie($r['deplacement.frais_hors_ile_cents'])" inputmode="decimal"
                         aide="60 $ par défaut, le tarif du site actuel. 0 pour ne rien facturer." />
            </div>
        </fieldset>

        <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <legend class="sr-only">Taxes</legend>
            <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="percent" class="text-marque" /> Taxes</h2>
            <label class="flex min-h-11 items-start gap-3">
                <input type="hidden" name="taxes_actives" value="0">
                <input type="checkbox" name="taxes_actives" value="1" class="mt-1 size-5 accent-marque" x-model="taxes" @checked($taxesActives)>
                <span><span class="block font-semibold">Le garage perçoit la TPS et la TVQ</span>
                    <span class="block text-texte-2">Coché : les prix s'affichent « avant taxes » et l'estimation montre les taxes. Décoché : aucune mention de taxes.</span></span>
            </label>
            <div x-show="taxes" class="grid gap-5 sm:grid-cols-2" @unless ($taxesActives) x-cloak @endunless>
                <x-champ nom="tps_taux" libelle="Taux de TPS (%)" :valeur="Taux::versSaisie($r['taxes.tps_taux'])" inputmode="decimal" aide="5 % au 16 novembre 2026." />
                <x-champ nom="tvq_taux" libelle="Taux de TVQ (%)" :valeur="Taux::versSaisie($r['taxes.tvq_taux'])" inputmode="decimal" aide="9,975 % au 16 novembre 2026." />
                <x-champ nom="tps_numero" libelle="Numéro de TPS" :valeur="$r['taxes.tps_numero']" facultatif placeholder="123456789 RT0001" autocomplete="off" />
                <x-champ nom="tvq_numero" libelle="Numéro de TVQ" :valeur="$r['taxes.tvq_numero']" facultatif placeholder="1234567890 TQ0001" autocomplete="off" />
            </div>
        </fieldset>

        <x-bouton type="submit"><x-icone nom="check" /> Enregistrer</x-bouton>
    </form>

    <section class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-labelledby="titre-exemple">
        <h2 id="titre-exemple" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="calculator" class="text-marque" /> Exemple d'estimation</h2>
        <p class="text-texte-2">Avec les réglages enregistrés, pour un service à {{ Format::montant(10_000) }} chez un client hors de l'île :</p>
        <dl class="max-w-md divide-y divide-separateur rounded-xl border border-separateur">
            <div class="flex justify-between gap-4 px-4 py-2"><dt>Service</dt><dd>{{ Format::montant($exemple->prixServiceCents) }}</dd></div>
            <div class="flex justify-between gap-4 px-4 py-2"><dt>Déplacement hors de l'île</dt><dd>{{ Format::montant($exemple->fraisDeplacementCents) }}</dd></div>
            @if ($exemple->taux)
                <div class="flex justify-between gap-4 px-4 py-2"><dt>TPS ({{ Format::taux($exemple->taux['tps']) }})</dt><dd>{{ Format::montant($exemple->tps()) }}</dd></div>
                <div class="flex justify-between gap-4 px-4 py-2"><dt>TVQ ({{ Format::taux($exemple->taux['tvq']) }})</dt><dd>{{ Format::montant($exemple->tvq()) }}</dd></div>
            @endif
            <div class="flex justify-between gap-4 px-4 py-2 font-bold"><dt>Total estimé</dt><dd>{{ Format::montant($exemple->total()) }}</dd></div>
        </dl>
        <p class="text-sm text-texte-3">Estimation — paiement sur place, aucun paiement en ligne.</p>
    </section>

    <section class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-labelledby="titre-test">
        <h2 id="titre-test" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="search" class="text-marque" /> Tester une adresse</h2>
        <p class="text-texte-2">Voyez la zone et les frais qu'un client verra pour cette adresse.</p>
        <form method="POST" action="{{ route('garage.parametres.frais.tester') }}" class="grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end" novalidate>
            @csrf
            <x-champ nom="test_code_postal" libelle="Code postal" placeholder="H7N 1A1" autocomplete="off" />
            <x-champ nom="test_ville" libelle="Ville" placeholder="Laval" autocomplete="off" />
            <x-bouton type="submit" variante="secondaire"><x-icone nom="search" /> Tester</x-bouton>
        </form>
        @if ($test)
            <p role="status" class="flex items-start gap-2 rounded-xl px-4 py-3 font-semibold {{ $test['gratuit'] ? 'bg-confirme-fond text-confirme' : 'bg-attente-fond text-attente' }}">
                <x-icone nom="map-pin" class="mt-0.5 shrink-0" /> <span>{{ $test['saisie'] }} → {{ $test['phrase'] }}</span>
            </p>
        @endif
    </section>
</x-layouts.garage>
