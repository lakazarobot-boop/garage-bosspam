<x-layouts.public :titre="$titre">
    <section class="mx-auto max-w-3xl space-y-8 px-4 py-16">
        <h1 class="text-3xl font-extrabold sm:text-4xl">{{ $titre }}</h1>
        <x-en-construction :etape="$etape">
            <p>{{ $texte }}</p>
        </x-en-construction>
        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton href="tel:{{ reglage('garage.telephone_lien') }}">
                <x-icone nom="phone" /> Appeler le {{ reglage('garage.telephone') }}
            </x-bouton>
            <x-bouton variante="secondaire" href="{{ route('accueil') }}">Retour à l'accueil</x-bouton>
        </div>
    </section>
</x-layouts.public>
