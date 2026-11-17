@php
    use App\Enums\StatutDemande;
    use App\Support\Deplacement;
    use App\Support\Format;
    $personne = auth('garage')->user();
@endphp
<x-layouts.garage :titre="'Demande '.$demande->ref">
    <div class="space-y-2">
        <a href="{{ route('garage.demandes') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Demandes</a>
        <h1 class="text-3xl font-extrabold">{{ $demande->nomComplet() }}</h1>
        <p class="flex flex-wrap items-center gap-3"><x-pastille :etat="$demande->status" /> <span class="text-texte-3">{{ $demande->ref }} · reçue le {{ Format::dateHeure($demande->created_at) }}</span></p>
    </div>

    <dl class="grid gap-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce sm:grid-cols-2">
        <div><dt class="text-sm font-semibold text-texte-3">Téléphone</dt><dd><a href="tel:{{ Format::lienTelephone($demande->phone) }}" class="font-bold text-marque underline underline-offset-4">{{ $demande->phone }}</a></dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Courriel</dt><dd class="font-bold break-all">{{ $demande->email }}</dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Lieu</dt><dd class="font-bold">{{ $demande->city }} {{ $demande->postal_code }}</dd>
            <dd class="text-texte-2">{{ Deplacement::phrase(Deplacement::zone($demande->postal_code, $demande->city)) }}</dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Véhicule</dt><dd class="font-bold">{{ $demande->vehicule() ?? 'non précisé' }}</dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Service</dt><dd class="font-bold">{{ $demande->service?->name ?? 'Je ne sais pas / soumission' }}</dd></div>
        <div><dt class="text-sm font-semibold text-texte-3">Quand</dt><dd class="font-bold">{{ $periodes[$demande->preferred_period] ?? '—' }}</dd></div>
        @if ($demande->message)
            <div class="sm:col-span-2"><dt class="text-sm font-semibold text-texte-3">Message</dt><dd class="whitespace-pre-line">{{ $demande->message }}</dd></div>
        @endif
        <div class="sm:col-span-2"><dt class="text-sm font-semibold text-texte-3">Consentement</dt><dd class="text-texte-2">donné le {{ Format::dateHeure($demande->consent_at) }} (politique « {{ $demande->privacy_policy_version }} »)</dd></div>
    </dl>

    @if ($demande->photos->isNotEmpty())
        <ul class="grid grid-cols-3 gap-3 sm:grid-cols-6" aria-label="Photos jointes">
            @foreach ($demande->photos as $photo)
                <li>
                    @if ($photo->estAffichable())
                        <a href="{{ route('garage.photo', $photo->ref) }}" target="_blank" rel="noopener"><img src="{{ route('garage.photo', $photo->ref) }}" alt="Photo jointe à la demande" class="aspect-square w-full rounded-xl object-cover" loading="lazy"></a>
                    @else
                        <a href="{{ route('garage.photo', $photo->ref) }}" class="flex aspect-square items-center justify-center rounded-xl bg-section p-2 text-center text-sm font-semibold text-marque underline">Photo HEIC</a>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($demande->status === StatutDemande::Nouvelle)
        <section aria-labelledby="titre-traiter" class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-traiter" class="text-lg font-bold">Traiter la demande</h2>
            @if ($personne->can('clients'))
                <form method="POST" action="{{ route('garage.demandes.convertir', $demande) }}" class="space-y-2">
                    @csrf
                    @if ($clientExistant && ! $clientExistant->trashed())
                        <p class="text-texte-2">Un client a déjà ce courriel : <a href="{{ route('garage.clients.show', $clientExistant) }}" class="font-semibold text-marque underline underline-offset-4">{{ $clientExistant->nomComplet() }} ({{ $clientExistant->ref }})</a>. La demande lui sera rattachée.</p>
                        @php($ecarts = array_filter([
                            mb_strtolower($clientExistant->nomComplet()) !== mb_strtolower($demande->nomComplet()) ? 'le nom (« '.$demande->nomComplet().' » dans la demande)' : null,
                            $clientExistant->phone && $clientExistant->phone !== $demande->phone ? 'le téléphone ('.$demande->phone.' dans la demande)' : null,
                        ]))
                        @if ($ecarts)
                            <p class="flex items-start gap-2 rounded-xl bg-attente-fond px-4 py-3 text-attente"><x-icone nom="circle-alert" class="mt-0.5 shrink-0" />
                                <span>Attention, la fiche diffère par {{ implode(' et ', $ecarts) }}. Vérifiez auprès du client avant de rattacher : quelqu'un a pu taper son courriel.</span></p>
                        @endif
                        @if ($demande->vehicule())
                            <label class="flex min-h-11 items-start gap-3">
                                <input type="checkbox" name="ajouter_vehicule" value="1" class="mt-1 size-5 accent-marque">
                                <span>Ajouter aussi le véhicule de la demande (« {{ $demande->vehicule() }} ») à sa fiche</span>
                            </label>
                        @endif
                        <x-bouton type="submit"><x-icone nom="user-check" /> Rattacher à ce client</x-bouton>
                    @else
                        <p class="text-texte-2">Crée la fiche du client (nom, téléphone, courriel, ville) et son code d'activation{{ $demande->vehicule() ? ', avec son véhicule' : '' }}.</p>
                        <x-bouton type="submit"><x-icone nom="user-plus" /> Convertir en client</x-bouton>
                    @endif
                </form>
            @else
                <p class="flex items-start gap-2 text-texte-2"><x-icone nom="lock" class="mt-0.5 shrink-0 text-texte-3" /> Convertir en client demande aussi le droit « Clients ».</p>
            @endif
            <form method="POST" action="{{ route('garage.demandes.refuser', $demande) }}" class="space-y-3 border-t border-separateur pt-5" novalidate>
                @csrf
                <x-champ-zone nom="motif" libelle="Refuser : motif pour le visiteur" :lignes="2" maxlength="500" aide="Il recevra ce motif par courriel (à partir de l'étape 6)." />
                <x-bouton type="submit" variante="danger" class="px-4"><x-icone nom="ban" /> Refuser</x-bouton>
            </form>
            <form method="POST" action="{{ route('garage.demandes.archiver', $demande) }}" class="border-t border-separateur pt-5">
                @csrf
                <x-bouton type="submit" variante="discret" class="px-4"><x-icone nom="archive" /> Archiver sans suite</x-bouton>
            </form>
        </section>
    @else
        <p class="rounded-xl bg-section px-4 py-3 text-texte-2">
            {{ $demande->status->libelle() }}@if ($demande->traitePar) par {{ $demande->traitePar->name }}@endif le {{ Format::dateHeure($demande->handled_at) }}.
            @if ($demande->client && auth('garage')->user()->can('clients'))
                Fiche : <a href="{{ route('garage.clients.show', $demande->client) }}" class="font-semibold text-marque underline underline-offset-4">{{ $demande->client->nomComplet() }}</a>.
            @endif
            @if ($demande->refusal_reason) Motif : « {{ $demande->refusal_reason }} ».@endif
        </p>
    @endif
</x-layouts.garage>
