{{-- LCAP : arrêt des rappels de vidange depuis le lien signé d'un courriel, sans connexion (revue Pat, étape 6, D1). --}}
<x-layouts.public :titre="$arretes ? 'Rappels de vidange arrêtés' : 'Arrêter les rappels de vidange'">
    <section class="mx-auto max-w-2xl space-y-6 px-4 py-16 text-center">
        @if ($arretes)
            <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-confirme-fond text-confirme"><x-icone nom="circle-check" class="size-7" /></span>
            <h1 class="text-3xl font-extrabold">C'est noté : plus de rappel de vidange</h1>
            <p class="text-lg text-texte-2">Vous ne recevrez plus de rappel de vidange pour votre {{ $vehicule->nom() }}. Vous pouvez les réactiver à tout moment dans votre espace client, sur la fiche du véhicule.</p>
            <x-bouton variante="secondaire" href="{{ route('accueil') }}">Retour à l'accueil</x-bouton>
        @else
            <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-pastille text-marque"><x-icone nom="bell-off" class="size-7" /></span>
            <h1 class="text-3xl font-extrabold">Arrêter les rappels de vidange ?</h1>
            <p class="text-lg text-texte-2">Pour votre {{ $vehicule->nom() }}. Vous n'avez pas besoin de vous connecter.</p>
            <form method="POST" action="{{ $action }}" class="flex justify-center">
                @csrf
                <x-bouton type="submit"><x-icone nom="bell-off" /> Arrêter les rappels</x-bouton>
            </form>
        @endif
    </section>
</x-layouts.public>
