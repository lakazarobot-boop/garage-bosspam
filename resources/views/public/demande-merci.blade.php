<x-layouts.public titre="Demande envoyée">
    <section class="mx-auto max-w-2xl space-y-6 px-4 py-16 text-center">
        <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-confirme-fond text-confirme"><x-icone nom="circle-check" class="size-7" /></span>
        <h1 class="text-3xl font-extrabold">Merci, votre demande est envoyée</h1>
        <p class="text-lg text-texte-2">Le garage vous répond au plus vite, par téléphone ou par courriel.@if ($ref) Votre numéro de demande : <strong class="text-texte">{{ $ref }}</strong>.@endif</p>
        <p class="text-texte-2">Pressé ? Appelez au <a href="tel:{{ reglage('garage.telephone_lien') }}" class="font-semibold text-marque underline underline-offset-4">{{ reglage('garage.telephone') }}</a>.</p>
        <x-bouton variante="secondaire" href="{{ route('accueil') }}">Retour à l'accueil</x-bouton>
    </section>
</x-layouts.public>
