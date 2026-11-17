@php
    use App\Enums\ModeConfirmation;
    use App\Support\Format;
    $changer = fn (string $etape) => route('client.reservation.etape', $etape);
    $lien = 'inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4';
@endphp
<x-etape-reservation etape="recapitulatif" :en-modification="$enModification">
    <div class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
        <div class="flex flex-wrap items-start justify-between gap-3 p-5">
            <dl><dt class="text-sm font-semibold text-texte-3">Service</dt><dd class="font-bold">{{ $service->name }} <span class="font-normal text-texte-2">· environ {{ Format::duree($service->duration_minutes) }}</span></dd></dl>
            <a href="{{ $changer('service') }}" class="{{ $lien }}">Changer<span class="sr-only"> le service</span></a>
        </div>
        <div class="flex flex-wrap items-start justify-between gap-3 p-5">
            <dl><dt class="text-sm font-semibold text-texte-3">Véhicule</dt><dd class="font-bold">{{ $vehicule?->nom() }}</dd></dl>
            <a href="{{ $changer('vehicule') }}" class="{{ $lien }}">Changer<span class="sr-only"> le véhicule</span></a>
        </div>
        <div class="flex flex-wrap items-start justify-between gap-3 p-5">
            <dl><dt class="text-sm font-semibold text-texte-3">Adresse</dt>
                <dd class="font-bold">{{ $brouillon['adresse']['address_line'] }}, {{ $brouillon['adresse']['city'] }} {{ $brouillon['adresse']['postal_code'] }}</dd>
                <dd class="text-texte-2">{{ $phraseZone }}</dd></dl>
            <a href="{{ $changer('adresse') }}" class="{{ $lien }}">Changer<span class="sr-only"> l'adresse</span></a>
        </div>
        <div class="flex flex-wrap items-start justify-between gap-3 p-5">
            <dl><dt class="text-sm font-semibold text-texte-3">Date et heure</dt><dd class="font-bold">{{ ucfirst(Format::date($debut)) }}, de {{ Format::heureRonde($debut) }} à {{ Format::heureRonde($fin) }} environ</dd></dl>
            <a href="{{ $changer('date') }}" class="{{ $lien }}">Changer<span class="sr-only"> la date et l'heure</span></a>
        </div>
    </div>

    <section aria-labelledby="titre-estimation" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-estimation" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="calculator" class="text-marque" /> Estimation</h2>
        <dl class="max-w-md divide-y divide-separateur rounded-xl border border-separateur">
            <div class="flex justify-between gap-4 px-4 py-2"><dt>{{ $service->name }}</dt>
                <dd>{{ $estimation->prixServiceCents !== null ? ($service->price_type->value === 'a_partir_de' ? 'à partir de ' : '').Format::montant($estimation->prixServiceCents) : ($service->prixPourClient() ?? 'prix donné par le garage') }}</dd></div>
            <div class="flex justify-between gap-4 px-4 py-2"><dt>Déplacement</dt><dd>{{ $estimation->fraisDeplacementCents === 0 ? 'gratuit' : Format::montant($estimation->fraisDeplacementCents) }}</dd></div>
            @if ($estimation->prixServiceCents !== null)
                @if ($estimation->taux)
                    <div class="flex justify-between gap-4 px-4 py-2"><dt>TPS ({{ Format::taux($estimation->taux['tps']) }})</dt><dd>{{ Format::montant($estimation->tps()) }}</dd></div>
                    <div class="flex justify-between gap-4 px-4 py-2"><dt>TVQ ({{ Format::taux($estimation->taux['tvq']) }})</dt><dd>{{ Format::montant($estimation->tvq()) }}</dd></div>
                @endif
                <div class="flex justify-between gap-4 px-4 py-2 font-bold"><dt>Total estimé</dt><dd>{{ $service->price_type->value === 'a_partir_de' ? 'à partir de ' : '' }}{{ Format::montant($estimation->total()) }}</dd></div>
            @else
                <div class="flex justify-between gap-4 px-4 py-2 font-bold"><dt>Total</dt><dd>donné par le garage</dd></div>
            @endif
        </dl>
        <p class="font-semibold text-texte-2">Estimation — paiement sur place, aucun paiement en ligne.</p>
    </section>

    <form method="POST" action="{{ route('client.reservation.confirmer') }}" enctype="multipart/form-data" class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" novalidate data-photos>
        @csrf
        <x-champ-zone nom="notes" libelle="Un mot pour le garage" :valeur="$brouillon['notes'] ?? null" facultatif :lignes="3" maxlength="1000"
                      aide="Un bruit, un voyant, où se garer, le code de la porte…" />
        <div class="space-y-1.5">
            <label for="champ-photos" class="block font-semibold">Photos <span class="font-normal text-texte-3">(facultatif)</span></label>
            <input id="champ-photos" name="photos[]" type="file" accept="image/*,.heic,.heif" multiple aria-describedby="aide-photos-rdv"
                   class="block w-full rounded-xl border border-bordure-champ bg-carte p-3 file:mr-3 file:rounded-lg file:border-0 file:bg-pastille file:px-4 file:py-2 file:font-semibold file:text-marque">
            <p id="aide-photos-rdv" class="text-sm text-texte-3">Un voyant, une pièce, un bruit filmé en photo : 3 au plus, 10 Mo chacune.</p>
        </div>
        <p class="flex items-start gap-2 rounded-xl bg-section px-4 py-3 text-texte-2">
            <x-icone nom="info" class="mt-0.5 shrink-0 text-marque" />
            @if ($enModification)
                Votre rendez-vous repassera en attente : le garage confirmera le changement.
            @elseif ($service->approval_mode === ModeConfirmation::Manuelle)
                Pour ce service, le garage confirme le rendez-vous lui-même : il restera « en attente » d'ici là.
            @else
                Votre rendez-vous sera confirmé tout de suite.
            @endif
        </p>
        <x-bouton type="submit"><x-icone nom="check" /> {{ $enModification ? 'Enregistrer les changements' : 'Confirmer le rendez-vous' }}</x-bouton>
    </form>
</x-etape-reservation>
