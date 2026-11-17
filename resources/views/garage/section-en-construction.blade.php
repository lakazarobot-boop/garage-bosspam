<x-layouts.garage :titre="$titre">
    <h1 class="text-3xl font-extrabold">{{ $titre }}</h1>
    <x-en-construction :etape="$etape">
        <p>{{ $texte }}</p>
    </x-en-construction>
    @if (request()->routeIs('garage.calendrier') && auth('garage')->user()->can('fermetures'))
        <p class="flex flex-wrap items-center gap-2 text-texte-2">
            En attendant le calendrier, vous pouvez déjà bloquer une période (vacances, journée pleine).
            <a href="{{ route('garage.fermetures') }}" class="inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4">Fermetures <x-icone nom="chevron-right" class="size-4" /></a>
        </p>
    @endif
</x-layouts.garage>
