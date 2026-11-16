<x-layouts.garage :titre="$titre">
    <h1 class="text-3xl font-extrabold">{{ $titre }}</h1>
    <x-en-construction :etape="$etape">
        <p>{{ $texte }}</p>
    </x-en-construction>
</x-layouts.garage>
