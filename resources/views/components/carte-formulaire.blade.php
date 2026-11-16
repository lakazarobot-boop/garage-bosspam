{{-- Carte centrée des petits formulaires (connexion, activation, mot de passe). --}}
@props(['icone', 'titre', 'sousTitre' => null, 'large' => false])
<section class="flex justify-center px-4 py-12 md:py-20">
    <div class="w-full {{ $large ? 'max-w-lg' : 'max-w-md' }} space-y-6 rounded-3xl border border-separateur bg-carte p-6 shadow-levee sm:p-8">
        <div class="space-y-2 text-center">
            <span class="mx-auto flex size-12 items-center justify-center rounded-xl bg-pastille text-marque">
                <x-icone :nom="$icone" class="size-6" />
            </span>
            <h1 class="text-2xl font-extrabold">{{ $titre }}</h1>
            @if ($sousTitre)
                <p class="text-texte-2">{{ $sousTitre }}</p>
            @endif
        </div>
        <x-flash />
        {{ $slot }}
    </div>
</section>
