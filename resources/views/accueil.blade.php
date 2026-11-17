{{--
    Page d'accueil — portée depuis l'ancienne version (client-portal/app/page.tsx, juin 2026).
    Sections et textes conservés ; thème clair (charte § 4 et § 5) ; boutons revus (cahier M1) :
    « Prendre rendez-vous » et « Obtenir une soumission » → demande ; « Créer mon compte » → « J'ai reçu mon code ».
--}}
<x-layouts.public>

    {{-- ===== BANDEAU : texte à gauche, photo à droite (photo au-dessus sur téléphone) ===== --}}
    <section class="bg-fond">
        <div class="mx-auto grid max-w-6xl items-center gap-10 px-4 py-10 md:py-16 lg:grid-cols-2 lg:gap-14 lg:py-20">
            <div class="order-2 space-y-7 lg:order-1">
                <p class="inline-flex items-center gap-2 rounded-full bg-pastille px-4 py-1.5 text-sm font-bold text-marque">
                    <x-icone nom="wrench" class="size-4" />
                    Service mobile à Montréal
                </p>

                <h1 class="text-4xl font-extrabold tracking-tight sm:text-5xl lg:text-6xl">
                    Mécanique automobile <span class="text-accent">à domicile</span> à Montréal
                </h1>

                <p class="max-w-xl text-lg text-texte-2 sm:text-xl">
                    Nous venons directement chez vous pour l'entretien et la réparation de votre véhicule.
                </p>

                <ul class="grid gap-x-6 gap-y-3 text-texte-2 sm:grid-cols-2">
                    <li class="flex items-center gap-2"><x-icone nom="house" class="text-marque" /> Service à domicile</li>
                    <li class="flex items-center gap-2"><x-icone nom="shield-check" class="text-marque" /> Aucun déplacement au garage</li>
                    <li class="flex items-center gap-2"><x-icone nom="calendar" class="text-marque" /> Réservation rapide en ligne</li>
                    <li class="flex items-center gap-2"><x-icone nom="clipboard-list" class="text-marque" /> Professionnel et transparent</li>
                </ul>

                <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                    <x-bouton href="{{ route('demande') }}" class="group">
                        Prendre rendez-vous
                        <x-icone nom="chevron-right" class="transition-transform group-hover:translate-x-1" />
                    </x-bouton>
                    <x-bouton variante="secondaire" href="{{ route('demande', ['type' => 'soumission']) }}">
                        Obtenir une soumission
                    </x-bouton>
                </div>

                <p class="text-texte-2">
                    Le garage vous a envoyé un code ?
                    <a href="{{ route('client.activer') }}" class="font-bold text-marque underline underline-offset-4 hover:text-marque-fonce">Activez votre compte</a>
                </p>
            </div>

            <div class="order-1 lg:order-2">
                <figure class="relative">
                    <div class="aspect-[3/2] overflow-hidden rounded-3xl shadow-levee">
                        <x-photo nom="hero" :largeur="1600" :hauteur="1067" prioritaire
                                 tailles="(min-width: 1024px) 560px, 100vw"
                                 alt="Mécanicien vu de dos, penché sous le capot ouvert d'une berline grise garée dans l'entrée d'un duplex montréalais en brique à escalier extérieur en fer forgé, une fourgonnette blanche stationnée derrière, par un matin d'été." />
                    </div>
                    {{-- Panneau opaque : jamais de texte posé directement sur la photo (charte § 7, règle 3) --}}
                    <figcaption class="absolute -bottom-5 left-4 flex items-center gap-3 rounded-2xl bg-carte px-4 py-3 shadow-levee sm:left-6">
                        <span class="flex size-10 items-center justify-center rounded-xl bg-pastille text-marque">
                            <x-icone nom="map-pin" />
                        </span>
                        <span class="leading-tight">
                            <span class="block font-bold">Déplacement gratuit</span>
                            <span class="block text-sm text-texte-2">sur l'île de Montréal</span>
                        </span>
                    </figcaption>
                </figure>
            </div>
        </div>
    </section>

    {{-- ===== POURQUOI NOUS ===== --}}
    <section id="pourquoi" class="bg-section px-4 py-16 md:py-20">
        <div class="mx-auto max-w-6xl">
            <h2 class="mb-12 text-center text-3xl font-extrabold sm:text-4xl">
                Pourquoi choisir <span class="text-marque">{{ reglage('garage.nom') }}</span> ?
            </h2>

            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['map-pin', 'Gain de temps', 'Nous nous déplaçons directement à votre domicile ou à votre travail.'],
                    ['clock', 'Simplicité', 'Prenez rendez-vous en quelques minutes, sans compliquer votre journée.'],
                    ['shield-check', 'Transparence', 'Aucune surprise et aucuns frais cachés. Prix clairs dès le départ.'],
                    ['car', 'Service personnalisé', 'Suivi adapté à votre véhicule et à ses besoins d\'entretien.'],
                ] as [$icone, $titre, $texte])
                    <article class="rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
                        <span class="mb-4 flex size-12 items-center justify-center rounded-xl bg-pastille text-marque">
                            <x-icone :nom="$icone" class="size-6" />
                        </span>
                        <h3 class="mb-2 text-lg font-bold">{{ $titre }}</h3>
                        <p class="text-texte-2">{{ $texte }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ===== SUIVI DU VÉHICULE ===== --}}
    <section id="suivi" class="px-4 py-16 md:py-20">
        <div class="mx-auto grid max-w-6xl items-center gap-12 lg:grid-cols-2">
            <div class="space-y-6">
                <h2 class="text-3xl font-extrabold sm:text-4xl">
                    Suivez l'entretien de <span class="text-accent">votre véhicule</span>
                </h2>
                <p class="text-lg text-texte-2">
                    Avec votre compte {{ reglage('garage.nom') }}, vous gardez le contrôle total de l'entretien de vos véhicules.
                </p>

                <ul class="space-y-4">
                    @foreach ([
                        ['clipboard-list', 'Suivre vos changements d\'huile'],
                        ['gauge', 'Consulter l\'historique des services'],
                        ['bell', 'Voir vos prochains entretiens recommandés'],
                        ['mail', 'Recevoir des rappels par courriel'],
                        ['car', 'Gérer plusieurs véhicules'],
                        ['calendar', 'Retrouver facilement vos rendez-vous'],
                    ] as [$icone, $texte])
                        <li class="flex items-center gap-3">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-pastille text-marque">
                                <x-icone :nom="$icone" class="size-4" />
                            </span>
                            <span class="text-texte-2">{{ $texte }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="rounded-3xl border border-separateur bg-carte p-6 shadow-levee sm:p-8">
                <div class="mb-5 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque">
                            <x-icone nom="gauge" />
                        </span>
                        <span class="text-lg font-bold">Estimation intelligente</span>
                    </div>
                    <span class="rounded-full bg-termine-fond px-3 py-1 text-sm font-semibold text-termine">Exemple</span>
                </div>
                <p class="mb-6 text-texte-2">
                    À partir du kilométrage, de l'année et des recommandations d'entretien, nous calculons automatiquement vos prochains rendez-vous.
                </p>

                <div class="space-y-4">
                    <div class="rounded-2xl bg-section p-5">
                        <p class="text-sm font-bold tracking-wide text-texte-3 uppercase">Prochain changement d'huile</p>
                        <p class="mt-1 text-4xl font-extrabold text-marque">4 200 <span class="text-lg font-bold">km</span></p>
                        <p class="mt-1 text-sm text-texte-3">ou 2 mois, selon la première échéance atteinte</p>
                    </div>
                    <div class="rounded-2xl bg-section p-5">
                        <p class="text-sm font-bold tracking-wide text-texte-3 uppercase">Entretien recommandé</p>
                        <p class="mt-1 text-4xl font-extrabold text-marque">12 <span class="text-lg font-bold">jours</span></p>
                        <p class="mt-1 text-sm text-texte-3">Révision des freins</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== NOS INTERVENTIONS (photos) ===== --}}
    <section id="interventions" class="bg-section px-4 py-16 md:py-20">
        <div class="mx-auto max-w-6xl">
            <h2 class="mb-3 text-center text-3xl font-extrabold sm:text-4xl">On se déplace chez vous</h2>
            <p class="mx-auto mb-12 max-w-2xl text-center text-lg text-texte-2">
                Été comme hiver, dans votre entrée ou au stationnement de votre travail.
            </p>
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['huile', 'Changement d\'huile', 'Mains en gants noirs versant de l\'huile moteur neuve, à l\'aide d\'un entonnoir, dans le moteur propre d\'une voiture au capot ouvert.'],
                    ['pneus', 'Changement de pneus', 'Mains gantées serrant avec un démonte-pneu les écrous d\'une roue munie d\'un pneu d\'hiver, sur une voiture grise garée dans une entrée enneigée.'],
                    ['freins', 'Changement de freins', 'Roue retirée laissant voir le disque et l\'étrier de frein d\'une voiture posée sur une chandelle, que des mains en gants de nitrile bleus nettoient à la brosse métallique.'],
                    ['camion', 'Un atelier sur roues', 'Fourgonnette blanche aux portes arrière ouvertes sur des étagères d\'outils bien rangées, garée dans une rue résidentielle de Montréal bordée de duplex en brique et d\'érables aux couleurs d\'automne.'],
                ] as [$nom, $titre, $alt])
                    <figure class="overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
                        <div class="aspect-[4/3]">
                            <x-photo :nom="$nom" :alt="$alt" tailles="(min-width: 1024px) 270px, (min-width: 640px) 50vw, 100vw" />
                        </div>
                        <figcaption class="px-5 py-4 font-bold">{{ $titre }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ===== APPEL FINAL : bande marque, texte blanc (6,96:1) ===== --}}
    <section class="bg-marque px-4 py-16 text-white md:py-20">
        <div class="mx-auto max-w-3xl space-y-6 text-center">
            <h2 class="text-3xl font-extrabold sm:text-4xl">
                Votre véhicule mérite un <span class="underline decoration-neon decoration-4 underline-offset-8">meilleur suivi</span>
            </h2>
            <p class="text-lg">
                Le garage crée votre compte et vous envoie votre code : vous suivez ensuite l'entretien de vos véhicules et vos rendez-vous en ligne.
            </p>
            <div class="flex flex-col items-center justify-center gap-3 sm:flex-row">
                <x-bouton variante="inverse" href="{{ route('demande') }}">Prendre rendez-vous</x-bouton>
                <x-bouton variante="contour-clair" href="{{ route('client.activer') }}">
                    <x-icone nom="key-round" /> J'ai reçu mon code
                </x-bouton>
            </div>
        </div>
    </section>

</x-layouts.public>
