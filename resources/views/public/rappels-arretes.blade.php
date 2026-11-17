<x-layouts.public titre="Rappels de vidange arrêtés">
    <section class="mx-auto max-w-2xl space-y-6 px-4 py-16 text-center">
        <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-confirme-fond text-confirme"><x-icone nom="circle-check" class="size-7" /></span>
        <h1 class="text-3xl font-extrabold">C'est noté : plus de rappel de vidange</h1>
        <p class="text-lg text-texte-2">Vous ne recevrez plus de rappel de vidange pour votre {{ $vehicule->nom() }}. Vous pouvez les réactiver à tout moment dans votre espace client, sur la fiche du véhicule.</p>
        <x-bouton variante="secondaire" href="{{ route('accueil') }}">Retour à l'accueil</x-bouton>
    </section>
</x-layouts.public>
