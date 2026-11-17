@php
    use App\Support\Format;
    $estimation = $rdv->estimation();
@endphp
<x-layouts.client :titre="'Rendez-vous du '.Format::dateCourte($rdv->starts_at)">
    <div class="space-y-2">
        <a href="{{ route('client.rendez-vous') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Mes rendez-vous</a>
        <h1 class="text-3xl font-extrabold">{{ ucfirst(Format::date($rdv->starts_at)) }}, {{ Format::heureRonde($rdv->starts_at) }}</h1>
        <p class="flex flex-wrap items-center gap-3"><x-pastille :etat="$rdv->status" /> <span class="text-texte-3">{{ $rdv->ref }}</span></p>
    </div>

    <dl class="grid gap-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce sm:grid-cols-2">
        <div><dt class="text-sm font-semibold text-texte-3">Service</dt><dd class="font-bold">{{ $rdv->service->name }}</dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Véhicule</dt><dd class="font-bold">{{ $rdv->vehicle?->nom() ?? '—' }}</dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Adresse</dt><dd class="font-bold">{{ $rdv->address_line }}, {{ $rdv->city }} {{ $rdv->postal_code }}</dd><dd class="text-texte-2">{{ $rdv->travel_zone->libelle() }}</dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Durée prévue</dt><dd class="font-bold">de {{ Format::heureRonde($rdv->starts_at) }} à {{ Format::heureRonde($rdv->ends_at) }} environ</dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Estimation</dt>
            <dd class="font-bold">{{ $estimation->prixServiceCents !== null ? Format::montant($estimation->total()) : 'donnée par le garage' }}</dd>
            <dd class="text-texte-2">Déplacement {{ $rdv->travel_fee_cents === 0 ? 'gratuit' : Format::montant($rdv->travel_fee_cents) }}{{ $rdv->tax_rates ? ' · taxes comprises dans l\'estimation' : '' }}. Paiement sur place.</dd></div>
        @if ($rdv->client_notes)
            <div class="sm:col-span-2"><dt class="text-sm font-semibold text-texte-3">Votre mot pour le garage</dt><dd class="whitespace-pre-line">{{ $rdv->client_notes }}</dd></div>
        @endif
    </dl>

    @if ($rdv->photos->isNotEmpty())
        <ul class="grid grid-cols-3 gap-3 sm:grid-cols-6" aria-label="Photos jointes">
            @foreach ($rdv->photos as $photo)
                <li>
                    @if ($photo->estAffichable())
                        <a href="{{ route('client.photo', $photo->ref) }}" target="_blank" rel="noopener"><img src="{{ route('client.photo', $photo->ref) }}" alt="Photo jointe au rendez-vous" class="aspect-square w-full rounded-xl object-cover" loading="lazy"></a>
                    @else
                        <a href="{{ route('client.photo', $photo->ref) }}" class="flex aspect-square items-center justify-center rounded-xl bg-section p-2 text-center text-sm font-semibold text-marque underline">Photo HEIC</a>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($rdv->modifiableParLeClient())
        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton variante="secondaire" href="{{ route('client.reservation.modifier', $rdv->ref) }}"><x-icone nom="pencil" /> Modifier</x-bouton>
            <form method="POST" action="{{ route('client.rendez-vous.annuler', $rdv->ref) }}">
                @csrf
                <x-bouton type="submit" variante="danger"><x-icone nom="x" /> Annuler le rendez-vous</x-bouton>
            </form>
        </div>
        <p class="text-texte-2">Possible jusqu'au {{ Format::dateHeure($rdv->starts_at->copy()->subHours((int) reglage('rdv.delai_modification_heures'))) }}. Une modification le remet en attente de confirmation.</p>
    @elseif ($rdv->status->retientUnCreneau() && $rdv->starts_at->isFuture())
        <p class="flex items-start gap-2 rounded-xl bg-section px-4 py-3 text-texte-2"><x-icone nom="phone" class="mt-0.5 shrink-0 text-marque" />
            <span>Pour changer ou annuler ce rendez-vous, appelez le garage au <a href="tel:{{ reglage('garage.telephone_lien') }}" class="font-semibold text-marque underline underline-offset-4">{{ reglage('garage.telephone') }}</a>.</span></p>
    @endif
</x-layouts.client>
