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
const depuisServeur = (texte) => new Date(texte.replace(' ', 'T'));
const heureDuJour = (d) => `${deux(d.getHours())}:${deux(d.getMinutes())}:00`;
const vide = () => ({ ref: null, client: '', service: '', avant: '', apres: '', mode: 'appliquer', message: '', alertes: [], forcer: false, erreur: '', peutProposer: false, retireProposition: false });

// Un refus qui n'est pas un message du garage (session expirée, droit retiré, rendez-vous disparu) se dit en
// français, sans jamais montrer un message technique du serveur (revue Pat, étape 5, D5).
const messageHttp = (statut) => ({
    401: 'Votre session a expiré : rechargez la page et reconnectez-vous.',
    419: 'Votre session a expiré : rechargez la page et reconnectez-vous.',
    403: 'Vous n’avez pas le droit de faire ce déplacement.',
    404: 'Ce rendez-vous n’existe plus : rechargez la page.',
}[statut] ?? 'Le déplacement n’a pas pu être enregistré. Rechargez la page, puis recommencez.');

// Grille de 6 h à 21 h, élargie si un rendez-vous (permis au garage hors des heures, D29) en sort (revue Pat, D7).
const GRILLE = { debut: '06:00:00', fin: '21:00:00' };

document.addEventListener('alpine:init', () => {
    window.Alpine.data('calendrierGarage', (config) => ({
        annonce: '',
        erreurFlux: '',
        envoi: false,
        numeroEnvoi: 0,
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
                slotMinTime: GRILLE.debut,
                slotMaxTime: GRILLE.fin,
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
                    end: info.allDay ? new Date(info.date.getTime() + 24 * 60 * 60 * 1000) : new Date(info.date.getTime() + 30 * 60 * 1000) }),
                dayCellDidMount: (arg) => arg.el.removeAttribute('aria-labelledby'), // le nom vient du contenu (axe : label-content-name-mismatch)
                longPressDelay: 350,
                eventLongPressDelay: 350,
                selectLongPressDelay: 350,
                // Le flux est demandé en JSON : sans session, le serveur répond 401 (pas une redirection qui ferait du
                // flux la « page demandée » à la reconnexion — revue Pat, D11).
                events: (infos, succes, echec) => this.charger(infos, succes, echec),
                eventsSet: (evenements) => this.ajusterGrille(evenements),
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

        async charger(infos, succes, echec) {
            try {
                const adresse = `${config.flux}?${new URLSearchParams({ start: infos.startStr, end: infos.endStr })}`;
                const reponse = await fetch(adresse, { headers: { Accept: 'application/json' } });
                if (!reponse.ok) throw new Error(String(reponse.status));
                this.erreurFlux = '';
                succes(await reponse.json());
            } catch (erreur) {
                this.erreurFlux = ['401', '419'].includes(erreur.message) ? messageHttp(401) : 'Le calendrier n’a pas pu charger les rendez-vous. Rechargez la page.';
                echec(erreur);
            }
        },

        // Élargit la grille (jour, semaine) pour qu'aucun rendez-vous ne soit hors de vue ; ne la rétrécit jamais
        // sous 6 h-21 h. Rappelée après chaque chargement ; ne change rien si rien ne déborde (pas de boucle).
        ajusterGrille(evenements) {
            let debut = GRILLE.debut;
            let fin = GRILLE.fin;
            for (const e of evenements) {
                if (e.display === 'background' || !e.start) continue;
                const d = heureDuJour(e.start);
                if (d < debut) debut = `${d.slice(0, 2)}:00:00`;
                const f = e.end && jourIso(e.end) !== jourIso(e.start) ? '24:00:00' : heureDuJour(e.end ?? e.start);
                if (f > fin) fin = f.slice(3) === '00:00' ? f : `${deux(Math.min(24, Number(f.slice(0, 2)) + 1))}:00:00`;
            }
            if (this.calendrier.getOption('slotMinTime') !== debut) this.calendrier.setOption('slotMinTime', debut);
            if (this.calendrier.getOption('slotMaxTime') !== fin) this.calendrier.setOption('slotMaxTime', fin);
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
            // Sans la fiche (droit « Calendrier » seul) : les détails, et « Déplacer » sans glisser (WCAG 2.5.7 — D8).
            const debut = info.event.extendedProps.debut ?? versServeur(info.event.start);
            this.details = { ...info.event.extendedProps, deplacable: info.event.startEditable, date: debut.slice(0, 10), heure: debut.slice(11, 16) };
            this.$nextTick(() => this.$refs.dialogueDetails.showModal());
        },

        ouvrirDeplacement(info) {
            this.infoDeplacement = info;
            this.preparerDeplacement(info.event.extendedProps, info.oldEvent.start, info.event.start);
        },

        deplacerSansGlisser() {
            if (!this.details?.date || !this.details?.heure) return;
            const p = this.details;
            this.$refs.dialogueDetails.close();
            this.infoDeplacement = null;
            this.preparerDeplacement(p, depuisServeur(p.debut), depuisServeur(`${p.date} ${p.heure}`));
        },

        preparerDeplacement(p, avant, apres) {
            this.deplacement = { ...vide(), ref: p.ref, version: p.version, client: p.client, service: p.service, peutProposer: p.peutProposer,
                // « Appliquer » sur un rendez-vous qui a une autre date proposée la retire : on le dit (D9).
                retireProposition: p.statut === 'proposition',
                avant: quand(avant), apres: quand(apres), debut: versServeur(apres) };
            this.$nextTick(() => this.$refs.dialogueDeplacer.showModal());
        },

        // Annuler (ou Échap) est sans effet pendant un envoi : la réponse arrivera à SA boîte (revue Pat, J1).
        fermerDeplacement() {
            if (this.envoi) return;
            this.infoDeplacement?.revert();
            this.infoDeplacement = null;
            this.$refs.dialogueDeplacer.close();
        },

        async envoyerDeplacement() {
            if (this.envoi) return;
            this.envoi = true;
            const numero = ++this.numeroEnvoi;
            const deplacement = this.deplacement;
            deplacement.erreur = '';
            try {
                const reponse = await fetch(config.deplacer.replace('__REF__', deplacement.ref), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf },
                    body: JSON.stringify({ debut: deplacement.debut, mode: deplacement.mode, version: deplacement.version,
                        message: deplacement.mode === 'proposer' ? deplacement.message : null, forcer: deplacement.forcer }),
                });
                const donnees = await reponse.json().catch(() => ({}));
                if (numero !== this.numeroEnvoi) return; // réponse d'un envoi dépassé : ignorée
                if (reponse.ok && donnees.statut === 'ok') {
                    this.infoDeplacement = null; // gardé à sa nouvelle place : le flux rechargé dira la vérité
                    this.$refs.dialogueDeplacer.close();
                    this.annoncer(donnees.message);
                    this.calendrier.refetchEvents();
                } else if (donnees.statut === 'alertes') {
                    deplacement.alertes = donnees.alertes;
                } else if (donnees.statut === 'erreur' && donnees.message) {
                    deplacement.erreur = donnees.message; // un refus de la porte, en français
                } else {
                    deplacement.erreur = reponse.status === 422 ? 'Ce déplacement est incomplet : rechargez la page, puis recommencez.' : messageHttp(reponse.status);
                }
            } catch {
                if (numero === this.numeroEnvoi) deplacement.erreur = 'Pas de réponse du serveur : vérifiez la connexion, puis recommencez.';
            } finally {
                if (numero === this.numeroEnvoi) this.envoi = false;
            }
        },

        ouvrirCreneau(info) {
            if (!config.nouveauRendezVous && !config.bloquer) return;
            this.calendrier.unselect();
            const debut = info.start;
            // Fin exclusive : une sélection de journées entières finit à minuit du lendemain (revue Pat, J3).
            const dernierInstant = new Date(info.end.getTime() - 1);
            const plusieursJours = jourIso(dernierInstant) !== jourIso(debut);
            const journees = info.allDay || plusieursJours;
            const parametres = (objet) => new URLSearchParams(objet).toString();
            this.creneau = {
                titre: journees
                    ? (plusieursJours ? `Du ${jourLisible(debut)} au ${jourLisible(dernierInstant)}` : jourLisible(debut))
                    : `${jourLisible(debut)}, ${heureLisible(debut)}`,
                jour: jourIso(debut),
                lienRendezVous: config.nouveauRendezVous ? `${config.nouveauRendezVous}?${parametres(journees ? { date: jourIso(debut) } : { date: jourIso(debut), heure: heureIso(debut) })}` : null,
                lienBloquer: config.bloquer ? `${config.bloquer}?${parametres(journees
                    ? { type: 'jours', date: jourIso(debut), au: jourIso(dernierInstant) }
                    : { type: 'plage', date: jourIso(debut), debut: heureIso(debut), fin: heureIso(info.end) })}` : null,
                libelleBloquer: journees ? (plusieursJours ? 'Bloquer ces journées' : 'Bloquer la journée') : `Bloquer de ${heureLisible(debut)} à ${heureLisible(info.end)}`,
                lienJour: info.allDay && !plusieursJours,
            };
            this.$nextTick(() => this.$refs.dialogueCreneau.showModal());
        },

        fermerCreneau() {
            this.$refs.dialogueCreneau.close();
        },

        voirJour() {
            this.calendrier.changeView('timeGridDay', this.creneau.jour);
            this.fermerCreneau();
        },

        annoncer(texte) {
            this.erreurFlux = '';
            this.annonce = texte;
        },
    }));
});
