@php
    use App\Enums\ModeConfirmation;
    use App\Enums\TypePrix;
    use App\Http\Requests\Garage\ServiceRequest;
    use App\Support\Format;
    use App\Support\Montant;
    $typeChoisi = old('price_type', $service->price_type?->value ?? TypePrix::Fixe->value);
    $modeChoisi = old('approval_mode', $service->approval_mode?->value ?? ModeConfirmation::Automatique->value);
    $durees = collect(ServiceRequest::durees())->mapWithKeys(fn ($m) => [$m => Format::duree($m)])->all();
    $battements = collect(ServiceRequest::battements())->mapWithKeys(fn ($m) => [$m => $m === 0 ? 'Aucun' : Format::duree($m)])->all();
    $taxes = reglage('taxes.actives');
@endphp
<div class="space-y-8" x-data="{ type: @js($typeChoisi) }">
    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <legend class="sr-only">Le service</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="wrench" class="text-marque" /> Le service</h2>
        <x-champ nom="name" libelle="Nom" :valeur="$service->name" maxlength="80" required />
        <x-champ-zone nom="description" libelle="Description" :valeur="$service->description" facultatif :lignes="3" maxlength="500"
                      aide="Une phrase que vos clients lisent au moment de choisir le service." />
    </fieldset>

    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <legend class="sr-only">Durée</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="timer" class="text-marque" /> Durée</h2>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-champ-choix nom="duration_minutes" libelle="Durée du travail" :options="$durees" :valeur="$service->duration_minutes"
                           aide="Le temps passé chez le client." />
            <x-champ-choix nom="buffer_minutes" libelle="Temps de route ensuite" :options="$battements" :valeur="$service->buffer_minutes"
                           aide="Pour vous rendre chez le client suivant : il bloque aussi l'agenda." />
        </div>
    </fieldset>

    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-describedby="aide-prix">
        <legend class="sr-only">Prix</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="receipt" class="text-marque" /> Prix</h2>
        <p id="aide-prix" class="text-texte-2">Une estimation pour le client : rien n'est payé en ligne, vous encaissez sur place.</p>
        @error('price_type')
            <p class="flex items-start gap-1.5 text-sm font-semibold text-erreur"><x-icone nom="circle-alert" class="mt-0.5 size-4" /> {{ $message }}</p>
        @enderror
        <div class="grid gap-3 sm:grid-cols-3">
            @foreach (TypePrix::cases() as $type)
                <label class="flex items-start gap-3 rounded-xl border border-separateur p-4 has-[:checked]:border-marque has-[:checked]:bg-pastille">
                    <input type="radio" name="price_type" value="{{ $type->value }}" class="mt-1 size-5 shrink-0 accent-marque"
                           x-model="type" @checked($typeChoisi === $type->value)>
                    <span><span class="block font-bold">{{ $type->libelle() }}</span>
                        <span class="block text-texte-2">{{ $type->aide() }}</span></span>
                </label>
            @endforeach
        </div>
        <div x-show="type !== '{{ TypePrix::SurSoumission->value }}'" class="max-w-xs">
            <x-champ nom="prix" libelle="Montant en dollars" :valeur="Montant::versSaisie($service->price_cents)" inputmode="decimal" placeholder="89,99"
                     :aide="$taxes ? 'Avant taxes : la TPS et la TVQ s\'ajoutent à l\'estimation.' : 'Le montant que le client verra.'" />
        </div>
        <label class="flex min-h-11 items-start gap-3">
            <input type="hidden" name="show_price" value="0">
            <input type="checkbox" name="show_price" value="1" class="mt-1 size-5 accent-marque" @checked(old('show_price', $service->show_price))>
            <span><span class="block font-semibold">Afficher le prix aux clients</span>
                <span class="block text-texte-2">Décoché, le client ne voit aucun prix pour ce service ; vous le lui donnez vous-même.</span></span>
        </label>
    </fieldset>

    <fieldset class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <legend class="sr-only">Confirmation des rendez-vous</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="calendar-check" class="text-marque" /> Confirmation des rendez-vous</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (ModeConfirmation::cases() as $mode)
                <label class="flex items-start gap-3 rounded-xl border border-separateur p-4 has-[:checked]:border-marque has-[:checked]:bg-pastille">
                    <input type="radio" name="approval_mode" value="{{ $mode->value }}" class="mt-1 size-5 shrink-0 accent-marque" @checked($modeChoisi === $mode->value)>
                    <span><span class="block font-bold">{{ $mode->libelle() }}</span>
                        <span class="block text-texte-2">{{ $mode->aide() }}</span></span>
                </label>
            @endforeach
        </div>
    </fieldset>

    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-describedby="aide-suspension">
        <legend class="sr-only">Suspension saisonnière</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="snowflake" class="text-marque" /> Suspension saisonnière <span class="font-normal text-texte-3">(facultatif)</span></h2>
        <p id="aide-suspension" class="text-texte-2">Pour retirer le service un temps sans le désactiver : les pneus hors saison, par exemple. Il revient tout seul le lendemain de la date choisie.</p>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-champ nom="suspended_until" libelle="Suspendu jusqu'au (inclus)" type="date" :valeur="$service->estSuspendu() ? $service->suspended_until->toDateString() : null" :min="today()->toDateString()"
                     aide="Laissez vide pour ne pas suspendre." />
            <x-champ nom="suspension_message" libelle="Message aux clients" :valeur="$service->estSuspendu() ? $service->suspension_message : null" maxlength="160" facultatif
                     placeholder="Les changements de pneus reprennent le 1er avril." />
        </div>
    </fieldset>
</div>
