{{-- Politique de confidentialité (Loi 25, cahier § 7 et § 7.1). Les durées viennent de config/conservation.php : la
     politique dit toujours ce que le code fait. ⚠️ À faire valider par le garage (responsable de ses renseignements)
     avant toute donnée réelle ; changer une durée ou une pratique = nouvelle version (config garage.politique_version). --}}
@php
    $d = config('conservation');
    $nom = reglage('garage.nom');
    $nomLegal = reglage('garage.nom_legal') ?: $nom;
    $responsable = reglage('confidentialite.responsable_nom') ?: 'le propriétaire du garage';
    $courriel = reglage('confidentialite.responsable_courriel') ?: reglage('garage.courriel');
    $date = \Illuminate\Support\Carbon::parse(config('garage.politique_date'))->locale('fr_CA')->isoFormat('D MMMM YYYY');
@endphp
<x-layouts.public titre="Politique de confidentialité">
    <article class="mx-auto max-w-3xl space-y-10 px-4 py-12 md:py-16">
        <header class="space-y-3">
            <h1 class="text-3xl font-extrabold sm:text-4xl">Politique de confidentialité</h1>
            <p class="text-texte-2">{{ $nomLegal }} · version du {{ $date }} ({{ config('garage.politique_version') }})</p>
            <p class="text-lg">Vos renseignements personnels servent à une chose : prendre vos rendez-vous et entretenir votre véhicule. Nous n'en recueillons pas plus qu'il le faut, nous ne les vendons pas, et nous les détruisons quand nous n'en avons plus besoin.</p>
        </header>

        <section aria-labelledby="p-responsable" class="space-y-3">
            <h2 id="p-responsable" class="text-2xl font-bold">1. Qui est responsable</h2>
            <p>{{ $nomLegal }} ({{ $nom }}), mécanicien à domicile dans le {{ reglage('garage.zone') }}, est responsable des renseignements personnels recueillis par ce site.</p>
            <p>Notre responsable de la protection des renseignements personnels est <strong>{{ $responsable }}</strong>. Pour toute question ou demande :
                <a href="mailto:{{ $courriel }}" class="font-semibold text-marque underline underline-offset-4">{{ $courriel }}</a>, ou le
                <a href="tel:{{ reglage('garage.telephone_lien') }}" class="font-semibold text-marque underline underline-offset-4">{{ reglage('garage.telephone') }}</a>.</p>
        </section>

        <section aria-labelledby="p-quoi" class="space-y-3">
            <h2 id="p-quoi" class="text-2xl font-bold">2. Ce que nous recueillons, et pourquoi</h2>
            <dl class="space-y-4">
                <div><dt class="font-bold">Si vous nous écrivez par le formulaire « Demande »</dt>
                    <dd class="text-texte-2">Nom, courriel, téléphone, ville et code postal, véhicule, service souhaité, message et photos que vous choisissez de joindre. Pour vous répondre et, si vous le voulez, ouvrir votre dossier de client.</dd></div>
                <div><dt class="font-bold">Si vous êtes client (compte ouvert par le garage)</dt>
                    <dd class="text-texte-2">Vos coordonnées et l'adresse où intervenir ; vos véhicules (marque, modèle, année, plaque, NIV, kilométrage, vidanges, pneus, photos, notes) ; vos rendez-vous (dates, services, adresse, estimation, vos mots, vos photos). Pour prendre et faire vos rendez-vous, vous en aviser par courriel, et suivre l'entretien de vos véhicules.</dd></div>
                <div><dt class="font-bold">Notes du garage</dt>
                    <dd class="text-texte-2">Le garage peut noter sur votre dossier et sur vos rendez-vous ce qui sert à bien faire le travail (accès au véhicule, consignes, observations). Ces notes internes ne paraissent pas dans votre espace client ; vous y avez accès sur demande à notre responsable (section 8).</dd></div>
                <div><dt class="font-bold">Rappels de vidange</dt>
                    <dd class="text-texte-2">Seulement si vous les demandez, véhicule par véhicule. Nous gardons la date de votre accord et, si vous les arrêtez, la date de l'arrêt. Chaque rappel contient un lien pour les arrêter, sans vous connecter.</dd></div>
                <div><dt class="font-bold">Notre équipe</dt>
                    <dd class="text-texte-2">Le compte de chaque employé et un journal de ses gestes (sans vos données), pour la sécurité.</dd></div>
                <div><dt class="font-bold">Fonctionnement du site</dt>
                    <dd class="text-texte-2">Un témoin de session (pour rester connecté) et un jeton de sécurité contre la falsification de formulaires. Les journaux techniques du serveur contiennent des adresses IP. <strong>Aucun</strong> témoin publicitaire ni de mesure d'audience ; les polices de caractères sont servies par le site lui-même ; rien n'est transmis à Google ni à un réseau social.</dd></div>
            </dl>
            <p>Nous ne recueillons pas de renseignement de paiement : vous payez sur place.</p>
        </section>

        <section aria-labelledby="p-consentement" class="space-y-3">
            <h2 id="p-consentement" class="text-2xl font-bold">3. Votre consentement</h2>
            <p>Vous consentez en cochant la case prévue, sur le formulaire « Demande » et à l'activation de votre compte ; nous gardons la date et la version de la politique acceptée. Vous pouvez retirer votre consentement en tout temps (section 8) ; certaines fins ne seront alors plus possibles, comme prendre un rendez-vous en ligne.</p>
        </section>

        <section aria-labelledby="p-qui" class="space-y-3">
            <h2 id="p-qui" class="text-2xl font-bold">4. Qui y a accès</h2>
            <ul class="list-disc space-y-2 pl-6">
                <li>Le propriétaire du garage et les employés, <strong>chacun selon les droits</strong> que le propriétaire lui donne (par exemple, un employé peut voir le calendrier sans voir les fiches des clients).</li>
                <li>Notre prestataire Web, qui développe, héberge la démonstration et entretient le site <strong>pour notre compte</strong>, en vertu d'un contrat écrit qui l'oblige à la confidentialité et lui interdit tout autre usage.</li>
                <li>Notre hébergeur Web et notre fournisseur de courriel, qui conservent les données et acheminent les courriels du garage.</li>
            </ul>
            <p>Nous ne vendons ni ne louons vos renseignements, et ne les communiquons à personne d'autre, sauf si la loi l'exige.</p>
            <p><strong>Hors du Québec.</strong> Si les serveurs de notre hébergeur ou de notre fournisseur de courriel se trouvent hors du Québec, nous évaluons d'abord, par une évaluation des facteurs relatifs à la vie privée, que vos renseignements y bénéficient d'une protection adéquate, et un contrat écrit encadre ce transfert.</p>
        </section>

        <section aria-labelledby="p-duree" class="space-y-3">
            <h2 id="p-duree" class="text-2xl font-bold">5. Combien de temps nous les gardons</h2>
            <p>Nous gardons vos renseignements le temps nécessaire, puis nous les <strong>détruisons</strong> automatiquement. Il ne reste ensuite que des nombres (combien de rendez-vous par mois), sans rien qui vous identifie.</p>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left">
                    <thead><tr class="border-b-2 border-separateur"><th scope="col" class="py-2 pr-4">Renseignements</th><th scope="col" class="py-2">Durée</th></tr></thead>
                    <tbody class="divide-y divide-separateur">
                        <tr><td class="py-2 pr-4">Votre compte, vos véhicules, vos rendez-vous et leurs photos de véhicule</td><td class="py-2">tant que vous êtes client, puis <strong>{{ $d['compte_inactif_mois'] }} mois sans aucune activité</strong> ; un courriel vous prévient {{ $d['avis_jours_avant'] }} jours avant (une connexion suffit à garder le compte)</td></tr>
                        <tr><td class="py-2 pr-4">Photos jointes à un rendez-vous</td><td class="py-2">{{ $d['photos_rendez_vous_mois'] }} mois après le rendez-vous</td></tr>
                        <tr><td class="py-2 pr-4">Demande envoyée par le site, sans suite</td><td class="py-2">{{ $d['demande_mois'] }} mois après le dernier échange</td></tr>
                        <tr><td class="py-2 pr-4">Véhicule ou photo que vous supprimez</td><td class="py-2">{{ $d['corbeille_jours'] }} jours (pour réparer une erreur), puis détruit</td></tr>
                        <tr><td class="py-2 pr-4">Votre compte, si vous demandez sa suppression</td><td class="py-2">au plus {{ $d['suppression_demandee_jours'] }} jours après la demande</td></tr>
                        <tr><td class="py-2 pr-4">Journaux du personnel et du serveur</td><td class="py-2">{{ $d['journal_mois'] }} mois</td></tr>
                        <tr><td class="py-2 pr-4">Copies de sauvegarde</td><td class="py-2">remplacées en 30 jours au plus</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="text-texte-2">Pourquoi 3 ans pour un compte inactif : c'est le délai pour faire valoir un droit après une réparation (Code civil du Québec, art. 2925), garantie légale comprise.</p>
        </section>

        <section aria-labelledby="p-securite" class="space-y-3">
            <h2 id="p-securite" class="text-2xl font-bold">6. Comment nous les protégeons</h2>
            <p>Connexion chiffrée (HTTPS) ; mots de passe jamais conservés en clair ; codes d'activation chiffrés ; accès par droits et journalisés ; photos rangées hors du site public et servies seulement aux personnes autorisées. Si un incident menace vos renseignements, nous le consignons dans notre registre et, s'il présente un risque de préjudice sérieux, nous avisons la Commission d'accès à l'information et les personnes concernées.</p>
        </section>

        <section aria-labelledby="p-courriels" class="space-y-3">
            <h2 id="p-courriels" class="text-2xl font-bold">7. Nos courriels</h2>
            <p>Nous n'envoyons que des courriels liés à vos demandes et à vos rendez-vous (accusés, confirmations, changements, rappel la veille), et les rappels de vidange que vous avez demandés. Jamais de publicité.</p>
        </section>

        <section aria-labelledby="p-droits" class="space-y-3">
            <h2 id="p-droits" class="text-2xl font-bold">8. Vos droits</h2>
            <ul class="list-disc space-y-2 pl-6">
                <li><strong>Accéder</strong> à vos renseignements et les <strong>faire corriger</strong> ;</li>
                <li>les <strong>recevoir</strong> dans un format structuré : depuis votre espace client, « Profil », puis « Mes données » ;</li>
                <li>faire <strong>supprimer</strong> votre compte : depuis « Profil » (au plus {{ $d['suppression_demandee_jours'] }} jours) ;</li>
                <li><strong>retirer</strong> votre consentement, en tout temps.</li>
            </ul>
            <p>Écrivez à notre responsable ({{ $courriel }}) : nous répondons dans les 30 jours. Si vous n'êtes pas satisfait, vous pouvez porter plainte à la <a href="https://www.cai.gouv.qc.ca" class="font-semibold text-marque underline underline-offset-4" rel="noopener">Commission d'accès à l'information du Québec</a>.</p>
        </section>

        <section aria-labelledby="p-changements" class="space-y-3">
            <h2 id="p-changements" class="text-2xl font-bold">9. Changements</h2>
            <p>Si cette politique change, nous publions ici la nouvelle version, avec sa date, et votre espace client l'annonce par un bandeau. Avant tout changement important (une nouvelle fin, un nouveau destinataire de vos renseignements), nous vous en avisons aussi par courriel ; si le changement demande votre consentement, nous vous le redemandons.</p>
        </section>
    </article>
</x-layouts.public>
