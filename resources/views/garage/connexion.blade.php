<x-layouts.public titre="Connexion du garage">
    <section class="flex justify-center px-4 py-12 md:py-20">
        <div class="w-full max-w-md space-y-6 rounded-3xl border border-separateur bg-carte p-6 shadow-levee sm:p-8">
            <div class="space-y-2 text-center">
                <span class="mx-auto flex size-12 items-center justify-center rounded-xl bg-pastille text-marque">
                    <x-icone nom="lock" class="size-6" />
                </span>
                <h1 class="text-2xl font-extrabold">Tableau de bord du garage</h1>
                <p class="text-texte-2">Réservé au propriétaire et aux employés du garage.</p>
            </div>

            @if (session('statut'))
                <p role="status" class="flex items-start gap-2 rounded-xl bg-succes-fond px-4 py-3 font-semibold text-confirme">
                    <x-icone nom="circle-check" class="mt-0.5" /> {{ session('statut') }}
                </p>
            @endif

            <form method="POST" action="{{ route('garage.connexion.store') }}" class="space-y-5" novalidate>
                @csrf
                <x-champ nom="email" libelle="Courriel" type="email" autocomplete="username" required autofocus />
                <x-champ nom="password" libelle="Mot de passe" type="password" autocomplete="current-password" required />

                <label class="flex min-h-11 items-center gap-3">
                    <input type="checkbox" name="remember" value="1" class="size-5 rounded border-bordure-champ accent-marque">
                    <span>Rester connecté sur cet appareil</span>
                </label>

                <x-bouton type="submit" class="w-full">
                    <x-icone nom="log-in" /> Se connecter
                </x-bouton>
            </form>

            <p class="text-center text-sm text-texte-3">
                Vous êtes client du garage ? <a href="{{ route('client.connexion') }}" class="font-semibold text-marque underline underline-offset-4">Accédez à votre espace</a>
            </p>
        </div>
    </section>
</x-layouts.public>
