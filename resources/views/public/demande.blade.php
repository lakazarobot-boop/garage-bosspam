@php use App\Support\Format; @endphp
<x-layouts.public titre="Demande de rendez-vous ou de soumission" :description="'Demandez un rendez-vous ou une soumission à '.reglage('garage.nom').', mécanicien à domicile : réponse rapide.'">
    <section class="mx-auto max-w-3xl space-y-8 px-4 py-12 md:py-16">
        <div class="space-y-2">
            <h1 class="text-3xl font-extrabold sm:text-4xl">Demande de rendez-vous ou de soumission</h1>
            <p class="text-lg text-texte-2">Dites-nous ce dont votre véhicule a besoin : le garage vous rappelle ou vous écrit pour fixer le rendez-vous. Déjà client ?
                <a href="{{ route('client.connexion') }}" class="font-semibold text-marque underline underline-offset-4">Connectez-vous</a> pour réserver vous-même.</p>
        </div>

        <form method="POST" action="{{ route('demande.store') }}" enctype="multipart/form-data" class="space-y-8" novalidate data-photos>
            @csrf
            @include('client._erreurs', ['sac' => $errors->default])
            {{-- Champ piège : invisible pour une personne, rempli par les robots. --}}
            <div class="hidden" aria-hidden="true">
                <label for="site_web">Ne pas remplir</label>
                <input id="site_web" name="site_web" type="text" tabindex="-1" autocomplete="off">
            </div>

            <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
                <legend class="sr-only">Vous</legend>
                <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="user-round" class="text-marque" /> Vous</h2>
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-champ nom="first_name" libelle="Prénom" autocomplete="given-name" required />
                    <x-champ nom="last_name" libelle="Nom" autocomplete="family-name" required />
                    <x-champ nom="phone" libelle="Téléphone" type="tel" autocomplete="tel" inputmode="tel" required />
                    <x-champ nom="email" libelle="Courriel" type="email" autocomplete="email" required />
                    <x-champ nom="city" libelle="Ville" autocomplete="address-level2" required />
                    <x-champ nom="postal_code" libelle="Code postal" autocomplete="postal-code" facultatif aide="Sur l'île de Montréal, le déplacement est gratuit." />
                </div>
            </fieldset>

            <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
                <legend class="sr-only">Votre véhicule et votre besoin</legend>
                <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="car" class="text-marque" /> Votre véhicule et votre besoin</h2>
                <div class="grid gap-5 sm:grid-cols-3">
                    <x-champ nom="vehicle_make" libelle="Marque" placeholder="Toyota" facultatif />
                    <x-champ nom="vehicle_model" libelle="Modèle" placeholder="Corolla" facultatif />
                    <x-champ nom="vehicle_year" libelle="Année" inputmode="numeric" facultatif />
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-champ-choix nom="service" libelle="Service souhaité" :valeur="old('service', 'inconnu')"
                                   :options="['inconnu' => 'Je ne sais pas / une soumission'] + $services->mapWithKeys(fn ($s) => [$s->slug => $s->name.($s->prixPourClient() ? ' — '.$s->prixPourClient() : '')])->all()" />
                    <x-champ-choix nom="preferred_period" libelle="Quand ?" :options="$periodes" :valeur="old('preferred_period', 'des_que_possible')" />
                </div>
                <x-champ-zone nom="message" libelle="Votre message" facultatif aide="Un bruit, un voyant, ce qui s'est passé : tout aide le garage à préparer sa visite." />
                <div class="space-y-1.5">
                    <label for="champ-photos" class="block font-semibold">Photos <span class="font-normal text-texte-3">(facultatif)</span></label>
                    <input id="champ-photos" name="photos[]" type="file" accept="image/*,.heic,.heif" multiple aria-describedby="aide-photos-demande"
                           class="block w-full rounded-xl border border-bordure-champ bg-carte p-3 file:mr-3 file:rounded-lg file:border-0 file:bg-pastille file:px-4 file:py-2 file:font-semibold file:text-marque">
                    <p id="aide-photos-demande" class="text-sm text-texte-3">Un voyant, une pièce : 3 photos au plus, 10 Mo chacune, iPhone compris.</p>
                </div>
            </fieldset>

            <div class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="consentement" value="1" class="mt-1 size-5 shrink-0 accent-marque" @checked(old('consentement'))
                           @error('consentement') aria-invalid="true" aria-describedby="erreur-consentement" @enderror>
                    <span>J'accepte que {{ reglage('garage.nom') }} utilise ces renseignements pour répondre à ma demande, comme le décrit la
                        <a href="{{ route('confidentialite') }}" class="font-semibold text-marque underline underline-offset-4">politique de confidentialité</a>.
                        Une demande sans suite est effacée 24 mois après notre dernier échange.</span>
                </label>
                @error('consentement')
                    <p id="erreur-consentement" class="flex items-start gap-1.5 text-sm font-semibold text-erreur"><x-icone nom="circle-alert" class="mt-0.5 size-4 shrink-0" /> {{ $message }}</p>
                @enderror
                <x-bouton type="submit"><x-icone nom="send" /> Envoyer ma demande</x-bouton>
            </div>
        </form>
    </section>
</x-layouts.public>
