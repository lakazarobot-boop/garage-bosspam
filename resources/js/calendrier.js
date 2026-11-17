// Calendrier du garage (étape 5, cahier M8). FullCalendar (vues standard, licence MIT) n'est chargé que sur cette
// page (import dynamique : un fichier à part). Les données viennent du flux JSON ; un déplacement passe par la même
// porte que la fiche (même choix « appliquer » ou « proposer », même version vue, mêmes alertes du garage).
const deux = (n) => String(n).padStart(2, '0');
const versServeur = (d) => `${d.getFullYear()}-${deux(d.getMonth() + 1)}-${deux(d.getDate())} ${deux(d.getHours())}:${deux(d.getMinutes())}`;
const jourIso = (d) => `${d.getFullYear()}-${deux(d.getMonth() + 1)}-${deux(d.getDate())}`;
const heureIso = (d) => `${deux(d.getHours())}:${deux(d.getMinutes())}`;
const heureLisible = (d) => `${d.getHours()} h${d.getMinutes() ? ` ${deux(d.getMinutes())}` : ''}`;
const jourLisible = (d) => {
    const texte = d.toLocaleDateString('fr-CA', { weekday: 'long', day: 'numeric', month: 'long' });
    return texte.charAt(0).toUpperCase() + texte.slice(1);
};
const quand = (d) => `${jourLisible(d)}, ${heureLisible(d)}`;
const vide = () => ({ ref: null, client: '', service: '', avant: '', apres: '', mode: 'appliquer', message: '', alertes: [], forcer: false, erreur: '', peutProposer: false });

document.addEventListener('alpine:init', () => {
    window.Alpine.data('calendrierGarage', (config) => ({
        annonce: '',
        envoi: false,
        deplacement: vide(),
        creneau: null,
        details: null,
        infoDeplacement: null,
        calendrier: null,

        async init() {
            const [{ Calendar }, { default: jour }, { default: grille }, { default: liste }, { default: interaction }, { default: frCa }] = await Promise.all([
                import('@fullcalendar/core'),
                import('@fullcalendar/daygrid'),
                import('@fullcalendar/timegrid'),
                import('@fullcalendar/list'),
                import('@fullcalendar/interaction'),
                import('@fullcalendar/core/locales/fr-ca'),
            ]);
            const petit = window.matchMedia('(max-width: 767px)').matches;
            const vues = 'timeGridDay,timeGridWeek,dayGridMonth,listWeek';

            this.calendrier = new Calendar(this.$refs.calendrier, {
                plugins: [jour, grille, liste, interaction],
                locale: frCa,
                initialView: config.vue ?? (petit ? 'timeGridDay' : 'timeGridWeek'),
                initialDate: config.jour ?? undefined,
                headerToolbar: petit ? { left: 'prev,next', center: 'title', right: 'today' } : { left: 'prev,next today', center: 'title', right: vues },
                footerToolbar: petit ? { center: vues } : false,
                buttonText: { today: 'Aujourd’hui', day: 'Jour', week: 'Semaine', month: 'Mois', list: 'Liste' },
                height: 'auto',
                slotMinTime: '06:00:00',
                slotMaxTime: '21:00:00',
                scrollTime: config.debutDefilement,
                slotDuration: '00:30:00',
                snapDuration: config.pas,
                slotLabelContent: (arg) => heureLisible(arg.date),
                eventTimeFormat: { hour: 'numeric', minute: '2-digit', omitZeroMinute: true },
                titleFormat: petit ? { day: 'numeric', month: 'short', year: 'numeric' } : undefined,
                businessHours: config.heuresOuverture,
                nowIndicator: true,
                allDaySlot: false,
                eventDisplay: 'block',
                dayMaxEvents: true,
                editable: true,
                eventDurationEditable: false,
                selectable: Boolean(config.nouveauRendezVous || config.bloquer),
                selectMirror: true,
                // Un clic (ou un toucher) sur un moment libre ouvre la boîte ; glisser à la souris sur 5 px au moins
                // choisit une plage ; au doigt, un appui long choisit une plage.
                selectMinDistance: 5,
                dateClick: (info) => this.ouvrirCreneau({ start: info.date, allDay: info.allDay,
                    end: info.allDay ? info.date : new Date(info.date.getTime() + 30 * 60 * 1000) }),
                dayCellDidMount: (arg) => arg.el.removeAttribute('aria-labelledby'), // le nom vient du contenu (axe : label-content-name-mismatch)
                longPressDelay: 350,
                eventLongPressDelay: 350,
                selectLongPressDelay: 350,
                events: { url: config.flux, failure: () => this.annoncer('Le calendrier n’a pas pu charger les rendez-vous. Rechargez la page.') },
                // Les flèches de FullCalendar sont des <span role="img"> sans texte : le bouton porte déjà son nom
                // (« Précédent », « Suivant ») ; l'icône est cachée aux lecteurs d'écran (axe : role-img-alt).
                datesSet: () => this.$refs.calendrier.querySelectorAll('.fc-icon').forEach((icone) => icone.setAttribute('aria-hidden', 'true')),
                eventContent: (arg) => this.contenu(arg),
                eventDidMount: (info) => this.decrire(info),
                eventClick: (info) => this.cliquer(info),
                eventDrop: (info) => this.ouvrirDeplacement(info),
                select: (info) => this.ouvrirCreneau(info),
            });
            this.calendrier.render();
        },

        // Contenu d'un événement : icône du statut + heure + client et service (le statut se lit aussi par le mot,
        // dans l'étiquette accessible et la légende ; jamais par la couleur seule).
        contenu(arg) {
            const e = arg.event;
            const p = e.extendedProps;
            if (e.display === 'background') {
                return { domNodes: [Object.assign(document.createElement('span'), { className: 'periode-bloquee-titre', textContent: e.title })] };
            }
            const racine = document.createElement('div');
            racine.className = 'rdv-contenu';
            const icone = document.getElementById(`icone-${p.type === 'proposition' ? 'proposee' : p.statut}`);
            if (icone) racine.append(icone.content.cloneNode(true));
            const texte = document.createElement('span');
            texte.className = 'rdv-texte';
            if (arg.view.type !== 'listWeek' && e.start) {
                const heure = document.createElement('strong');
                heure.textContent = `${heureLisible(e.start)}${e.end ? ` à ${heureLisible(e.end)}` : ''} `;
                texte.append(heure);
            }
            texte.append(document.createTextNode(e.title));
            racine.append(texte);
            return { domNodes: [racine] };
        },

        decrire(info) {
            const p = info.event.extendedProps;
            if (info.event.display === 'background') {
                info.el.setAttribute('title', p.libelle ?? info.event.title);
                return;
            }
            // Le nom accessible commence par le texte visible (WCAG 2.5.3), puis le statut en mots.
            const visible = info.el.textContent.replace(/\s+/g, ' ').trim();
            info.el.setAttribute('aria-label', `${visible}, ${p.libelleStatut}${info.event.startEditable ? ', déplaçable' : ''}`);
        },

        cliquer(info) {
            info.jsEvent.preventDefault();
            if (info.event.display === 'background') return;
            if (info.event.url) {
                window.location.href = info.event.url;
                return;
            }
            this.details = info.event.extendedProps;
            this.$refs.dialogueDetails.showModal();
        },

        ouvrirDeplacement(info) {
            const p = info.event.extendedProps;
            this.infoDeplacement = info;
            this.deplacement = { ...vide(), ref: p.ref, version: p.version, client: p.client, service: p.service, peutProposer: p.peutProposer,
                avant: quand(info.oldEvent.start), apres: quand(info.event.start), debut: versServeur(info.event.start) };
            this.$refs.dialogueDeplacer.showModal();
        },

        fermerDeplacement() {
            this.infoDeplacement?.revert();
            this.infoDeplacement = null;
            this.$refs.dialogueDeplacer.close();
        },

        async envoyerDeplacement() {
            this.envoi = true;
            this.deplacement.erreur = '';
            try {
                const reponse = await fetch(config.deplacer.replace('__REF__', this.deplacement.ref), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf },
                    body: JSON.stringify({ debut: this.deplacement.debut, mode: this.deplacement.mode, version: this.deplacement.version,
                        message: this.deplacement.mode === 'proposer' ? this.deplacement.message : null, forcer: this.deplacement.forcer }),
                });
                const donnees = await reponse.json().catch(() => ({}));
                if (reponse.ok && donnees.statut === 'ok') {
                    this.infoDeplacement = null; // gardé : le flux rechargé dira la vérité
                    this.$refs.dialogueDeplacer.close();
                    this.annoncer(donnees.message);
                    this.calendrier.refetchEvents();
                } else if (donnees.statut === 'alertes') {
                    this.deplacement.alertes = donnees.alertes;
                } else {
                    this.deplacement.erreur = donnees.message ?? Object.values(donnees.errors ?? {}).flat()[0] ?? 'Le déplacement n’a pas pu être enregistré.';
                }
            } catch {
                this.deplacement.erreur = 'Pas de réponse du serveur : vérifiez la connexion, puis recommencez.';
            }
            this.envoi = false;
        },

        ouvrirCreneau(info) {
            if (!config.nouveauRendezVous && !config.bloquer) return;
            this.calendrier.unselect();
            const debut = info.start;
            const journee = info.allDay;
            const fin = journee ? debut : info.end;
            const parametres = (objet) => new URLSearchParams(objet).toString();
            this.creneau = {
                titre: journee ? jourLisible(debut) : `${jourLisible(debut)}, ${heureLisible(debut)}`,
                jour: jourIso(debut),
                lienRendezVous: config.nouveauRendezVous ? `${config.nouveauRendezVous}?${parametres(journee ? { date: jourIso(debut) } : { date: jourIso(debut), heure: heureIso(debut) })}` : null,
                lienBloquer: config.bloquer ? `${config.bloquer}?${parametres(journee ? { type: 'jours', date: jourIso(debut) } : { type: 'plage', date: jourIso(debut), debut: heureIso(debut), fin: heureIso(fin) })}` : null,
                libelleBloquer: journee ? 'Bloquer la journée' : `Bloquer de ${heureLisible(debut)} à ${heureLisible(fin)}`,
                lienJour: journee,
            };
            this.$refs.dialogueCreneau.showModal();
        },

        fermerCreneau() {
            this.$refs.dialogueCreneau.close();
        },

        voirJour() {
            this.calendrier.changeView('timeGridDay', this.creneau.jour);
            this.fermerCreneau();
        },

        annoncer(texte) {
            this.annonce = texte;
        },
    }));
});
