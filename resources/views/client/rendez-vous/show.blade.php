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

    @php($proposition = $rdv->status->value === 'proposition' ? $rdv->propositionEnAttente : null)
    @if ($proposition)
        <section aria-labelledby="titre-proposition" class="space-y-4 rounded-2xl border-2 border-proposition bg-proposition-fond p-6">
            <h2 id="titre-proposition" class="flex items-center gap-2 text-lg font-bold text-proposition"><x-icone nom="calendar-range" /> Le garage vous propose une autre date</h2>
            <p class="text-xl font-bold">{{ ucfirst(Format::date($proposition->starts_at)) }}, {{ Format::heureRonde($proposition->starts_at) }}</p>
            <p class="text-texte-2">au lieu de {{ Format::date($rdv->starts_at) }}, {{ Format::heureRonde($rdv->starts_at) }}.</p>
            @if ($proposition->message)<p>Message du garage : « {{ $proposition->message }} »</p>@endif
            @if ($proposition->starts_at->isFuture())
                <div class="flex flex-col gap-3 sm:flex-row">
                    <form method="POST" action="{{ route('client.rendez-vous.proposition.accepter', $rdv->ref) }}">@csrf <input type="hidden" name="proposition" value="{{ $proposition->id }}">
                        <x-bouton type="submit" class="w-full sm:w-auto"><x-icone nom="check" /> Accepter cette date</x-bouton></form>
                    <form method="POST" action="{{ route('client.rendez-vous.proposition.refuser', $rdv->ref) }}">@csrf <input type="hidden" name="proposition" value="{{ $proposition->id }}">
                        <x-bouton type="submit" variante="secondaire" class="w-full sm:w-auto"><x-icone nom="x" /> Garder ma date</x-bouton></form>
                </div>
                <p class="text-texte-2">Si vous gardez votre date, elle repasse en attente et le garage vous recontacte.</p>
            @else
                <p class="text-texte-2">Cette date est passée : le garage va vous recontacter.</p>
            @endif
        </section>
    @endif

    @if ($rdv->status_reason && in_array($rdv->status->value, ['refuse', 'annule'], true))
        <p class="flex items-start gap-2 rounded-xl bg-section px-4 py-3"><x-icone nom="message-square" class="mt-0.5 shrink-0 text-marque" />
            <span><strong>Mot du garage :</strong> « {{ $rdv->status_reason }} »</span></p>
    @endif

    <dl class="grid gap-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce sm:grid-cols-2">
        <div><dt class="text-sm font-semibold text-texte-3">Service</dt><dd class="font-bold">{{ $rdv->service->name }}</dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Véhicule</dt><dd class="font-bold">{{ $rdv->vehicle?->nom() ?? '—' }}</dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Adresse</dt><dd class="font-bold">{{ $rdv->address_line }}, {{ $rdv->city }} {{ $rdv->postal_code }}</dd><dd class="text-texte-2">{{ $rdv->travel_zone->libelle() }}</dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Durée prévue</dt><dd class="font-bold">de {{ Format::heureRonde($rdv->starts_at) }} à {{ Format::heureRonde($rdv->ends_at) }} environ</dd></div>

        @if ($rdv->client_notes)
            <div class="sm:col-span-2"><dt class="text-sm font-semibold text-texte-3">Votre mot pour le garage</dt><dd class="whitespace-pre-line">{{ $rdv->client_notes }}</dd></div>
        @endif
    </dl>

    <section aria-labelledby="titre-estimation" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-estimation" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="calculator" class="text-marque" /> Estimation</h2>
        @include('client._estimation', ['estimation' => $estimation, 'typePrix' => $rdv->price_type, 'nomService' => $rdv->service->name])
    </section>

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
    @elseif ($rdv->status->retientUnCreneau() && $rdv->starts_at->isFuture() && ! $proposition)
        <p class="flex items-start gap-2 rounded-xl bg-section px-4 py-3 text-texte-2"><x-icone nom="phone" class="mt-0.5 shrink-0 text-marque" />
            <span>Pour changer ou annuler ce rendez-vous, appelez le garage au <a href="tel:{{ reglage('garage.telephone_lien') }}" class="font-semibold text-marque underline underline-offset-4">{{ reglage('garage.telephone') }}</a>.</span></p>
    @endif
</x-layouts.client>
