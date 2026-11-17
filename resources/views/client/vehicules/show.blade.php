@php
    use App\Http\Controllers\Client\VehiculeController;
    use App\Support\Format;
    $prochaine = $vehicule->prochaineVidange();
    $km = fn (?int $n) => $n === null ? '—' : number_format($n, 0, ',', ' ').' km';
@endphp
<x-layouts.client :titre="$vehicule->nom()">
    <div class="space-y-2">
        <a href="{{ route('client.vehicules') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Mes véhicules</a>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div class="space-y-1">
                <h1 class="text-3xl font-extrabold">{{ $vehicule->nom() }}</h1>
                <p class="text-texte-2">{{ $km($vehicule->mileage) }}@if ($vehicule->plate) · plaque {{ $vehicule->plate }}@endif</p>
            </div>
            <x-bouton variante="secondaire" href="{{ route('client.vehicules.edit', $vehicule->ref) }}" class="px-4"><x-icone nom="pencil" /> Modifier</x-bouton>
        </div>
    </div>

    <div class="grid gap-6 md:grid-cols-2">
        <section aria-labelledby="titre-vidange" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-vidange" class="flex flex-wrap items-center gap-2 text-lg font-bold"><x-icone nom="gauge" class="text-marque" /> Vidange <x-pastille :etat="$vehicule->etatVidange()" /></h2>
            <dl class="space-y-1 text-texte-2">
                <div><dt class="inline font-semibold text-texte">Dernière :</dt> <dd class="inline">{{ $vehicule->oil_last_change_date ? Format::date($vehicule->oil_last_change_date) : 'date inconnue' }}, {{ $km($vehicule->oil_last_change_km) }}</dd></div>
                <div><dt class="inline font-semibold text-texte">Prochaine :</dt> <dd class="inline">vers {{ $km($prochaine['km']) }}@if ($prochaine['date']) ou le {{ Format::date($prochaine['date']) }}@endif</dd></div>
                <div><dt class="inline font-semibold text-texte">Rappel par courriel :</dt> <dd class="inline">{{ $vehicule->oil_reminders_enabled ? 'oui' : 'non' }}</dd></div>
            </dl>
        </section>
        <section aria-labelledby="titre-pneus" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-pneus" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="snowflake" class="text-marque" /> Pneus</h2>
            <p class="text-texte-2">
                {{ $vehicule->tire_season?->libelle() ?? 'Type non précisé' }}@if ($vehicule->tire_size), {{ $vehicule->tire_size }}@endif
                @if ($vehicule->tires_on_rims !== null) · {{ $vehicule->tires_on_rims ? 'sur jantes' : 'sans jantes' }}@endif
            </p>
            @if ($vehicule->notes)
                <h3 class="font-bold">Notes</h3>
                <p class="whitespace-pre-line text-texte-2">{{ $vehicule->notes }}</p>
            @endif
        </section>
    </div>

    <section aria-labelledby="titre-photos" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-photos" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="camera" class="text-marque" /> Photos</h2>
        @if ($vehicule->photos->isEmpty())
            <p class="text-texte-2">Une photo du véhicule, d'un voyant ou d'une pièce aide le garage à préparer sa visite.</p>
        @else
            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($vehicule->photos as $photo)
                    <li class="space-y-2">
                        @if ($photo->estAffichable())
                            <a href="{{ route('client.photo', $photo->ref) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-xl border border-separateur">
                                <img src="{{ route('client.photo', $photo->ref) }}" alt="Photo du véhicule, ajoutée le {{ Format::dateCourte($photo->created_at) }}" class="aspect-square w-full object-cover" loading="lazy">
                            </a>
                        @else
                            <a href="{{ route('client.photo', $photo->ref) }}" class="flex aspect-square items-center justify-center rounded-xl border border-separateur bg-section p-3 text-center font-semibold text-marque underline">Photo iPhone (HEIC) à télécharger</a>
                        @endif
                        <form method="POST" action="{{ route('client.vehicules.photos.destroy', [$vehicule->ref, $photo->ref]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex min-h-11 items-center gap-1 font-semibold text-erreur hover:underline" aria-label="Retirer la photo du {{ Format::dateCourte($photo->created_at) }}"><x-icone nom="trash-2" class="size-4" /> Retirer</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($vehicule->photos->count() < VehiculeController::PHOTOS_MAX)
            <form method="POST" action="{{ route('client.vehicules.photos', $vehicule->ref) }}" enctype="multipart/form-data" class="space-y-3" data-photos>
                @csrf
                @include('client._erreurs', ['sac' => $errors->photos])
                <label for="champ-photos" class="block font-semibold">Ajouter des photos</label>
                <input id="champ-photos" name="photos[]" type="file" accept="image/*,.heic,.heif" multiple aria-describedby="aide-photos"
                       class="block w-full rounded-xl border border-bordure-champ bg-carte p-3 file:mr-3 file:rounded-lg file:border-0 file:bg-pastille file:px-4 file:py-2 file:font-semibold file:text-marque">
                <p id="aide-photos" class="text-sm text-texte-3">Depuis votre téléphone, iPhone compris. 10 Mo au plus par photo, {{ VehiculeController::PHOTOS_MAX }} par véhicule. Seuls vous et le garage les voyez.</p>
                <x-bouton type="submit" variante="secondaire"><x-icone nom="camera" /> Envoyer</x-bouton>
            </form>
        @endif
    </section>

    @if ($rendezVous->isNotEmpty())
        <section aria-labelledby="titre-historique" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-historique" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="clipboard-list" class="text-marque" /> Derniers rendez-vous</h2>
            <ul class="divide-y divide-separateur">
                @foreach ($rendezVous as $rdv)
                    <li><a href="{{ route('client.rendez-vous.show', $rdv->ref) }}" class="flex flex-wrap items-center justify-between gap-2 py-3 hover:text-marque">
                        <span>{{ Format::dateCourte($rdv->starts_at) }} · {{ $rdv->service->name }}</span> <x-pastille :etat="$rdv->status" /></a></li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.client>
