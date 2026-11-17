@php
    use App\Enums\SaisonPneus;
    use App\Http\Requests\Client\VehiculeRequest;
    use App\Models\Vehicle;
    $choix = old('oil_interval_choix', VehiculeRequest::choixIntervalle($vehicule->exists ? $vehicule : null));
    $intervalles = collect(Vehicle::INTERVALLES_KM)->mapWithKeys(fn ($km) => [$km => number_format($km, 0, ',', ' ').' km'])->all() + ['libre' => 'Autre (libre)'];
@endphp
<div class="space-y-8">
    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <legend class="sr-only">Le véhicule</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="car" class="text-marque" /> Le véhicule</h2>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-champ nom="make" libelle="Marque" :valeur="$vehicule->make" placeholder="Toyota" required />
            <x-champ nom="model" libelle="Modèle" :valeur="$vehicule->model" placeholder="Corolla" required />
            <x-champ nom="year" libelle="Année" :valeur="$vehicule->year" inputmode="numeric" facultatif />
            <x-champ nom="mileage" libelle="Kilométrage actuel" :valeur="$vehicule->mileage" inputmode="numeric" required aide="Celui du tableau de bord, en km." />
            <x-champ nom="plate" libelle="Plaque" :valeur="$vehicule->plate" facultatif autocapitalize="characters" />
            <x-champ nom="vin" libelle="NIV (numéro de série)" :valeur="$vehicule->vin" facultatif autocapitalize="characters" aide="17 caractères, sur le certificat d'immatriculation." />
        </div>
    </fieldset>

    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" x-data="{ choix: @js((string) $choix) }">
        <legend class="sr-only">Vidange</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="gauge" class="text-marque" /> Vidange</h2>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-champ nom="oil_last_change_date" libelle="Date de la dernière vidange" type="date" :valeur="$vehicule->oil_last_change_date?->toDateString()" :max="today()->toDateString()" facultatif />
            <x-champ nom="oil_last_change_km" libelle="Kilométrage à la dernière vidange" :valeur="$vehicule->oil_last_change_km" inputmode="numeric" facultatif />
            <div class="space-y-1.5">
                <label for="champ-oil_interval_choix" class="block font-semibold">Vidange tous les</label>
                <select id="champ-oil_interval_choix" name="oil_interval_choix" x-model="choix" class="block min-h-12 w-full rounded-xl border border-bordure-champ bg-carte px-4">
                    @foreach ($intervalles as $valeur => $libelle)
                        <option value="{{ $valeur }}" @selected((string) $choix === (string) $valeur)>{{ $libelle }}</option>
                    @endforeach
                </select>
            </div>
            <div x-show="choix === 'libre'" @if ($choix !== 'libre') x-cloak @endif>
                <x-champ nom="oil_interval_libre" libelle="Intervalle libre, en km" :valeur="$choix === 'libre' ? $vehicule->oil_interval_km : null" inputmode="numeric" />
            </div>
            <x-champ-choix nom="oil_interval_months" libelle="Ou au plus tard tous les" :options="collect([3, 4, 6, 9, 12])->mapWithKeys(fn ($m) => [$m => $m.' mois'])->all()" :valeur="$vehicule->oil_interval_months ?? 6"
                           aide="Selon ce qui arrive en premier." />
        </div>
        @error('oil_interval_km')
            <p class="flex items-start gap-1.5 text-sm font-semibold text-erreur"><x-icone nom="circle-alert" class="mt-0.5 size-4" /> {{ $message }}</p>
        @enderror
        <label class="flex min-h-11 items-start gap-3">
            <input type="hidden" name="oil_reminders_enabled" value="0">
            <input type="checkbox" name="oil_reminders_enabled" value="1" class="mt-1 size-5 accent-marque" @checked(old('oil_reminders_enabled', $vehicule->oil_reminders_enabled))>
            <span><span class="block font-semibold">M'écrire quand la vidange approche</span>
                <span class="block text-texte-2">Un seul courriel, au passage à « Bientôt dû ». Vous pouvez l'arrêter ici à tout moment.</span></span>
        </label>
    </fieldset>

    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <legend class="sr-only">Pneus</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="snowflake" class="text-marque" /> Pneus <span class="font-normal text-texte-3">(facultatif)</span></h2>
        <div class="grid gap-5 sm:grid-cols-3">
            <x-champ nom="tire_size" libelle="Dimension" :valeur="$vehicule->tire_size" placeholder="225/65R17" facultatif aide="Écrite sur le flanc du pneu." />
            <x-champ-choix nom="tire_season" libelle="Type" :options="['' => 'Je ne sais pas'] + collect(SaisonPneus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->libelle()])->all()" :valeur="$vehicule->tire_season?->value" />
            <x-champ-choix nom="tires_on_rims" libelle="Sur jantes ?" :options="['' => 'Je ne sais pas', '1' => 'Oui, sur jantes', '0' => 'Non']" :valeur="$vehicule->tires_on_rims === null ? '' : ($vehicule->tires_on_rims ? '1' : '0')" />
        </div>
    </fieldset>

    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <legend class="sr-only">Notes</legend>
        <x-champ-zone nom="notes" libelle="Notes" :valeur="$vehicule->notes" facultatif aide="Un bruit, un voyant, l'historique : ce que le garage doit savoir." />
    </fieldset>
</div>
