// Formulaire « rendez-vous » du garage (étape 4) : la durée suit le service choisi, et les heures libres du jour
// (dans les heures d'ouverture) s'affichent sous la date pour être choisies d'un toucher. Sans JavaScript, le
// formulaire marche quand même : on tape l'heure, le serveur la contrôle.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('formulaireRendezVous', (valeurs, durees, adresse, rdv, enModification) => ({
        ...valeurs,
        heures: [],
        jour: '',
        charge: false,
        serviceDepart: valeurs.service,

        init() {
            this.charger();
        },

        serviceChange() {
            if (!enModification || this.service !== this.serviceDepart) {
                this.duree = durees[this.service] ?? this.duree;
            }
            this.charger();
        },

        async charger() {
            if (!this.date || !this.duree) {
                this.heures = [];
                return;
            }
            this.charge = true;
            const p = new URLSearchParams({ jour: this.date, duree: this.duree, service: this.service });
            if (rdv) {
                p.set('rdv', rdv);
            }
            try {
                const reponse = await fetch(`${adresse}?${p}`, { headers: { Accept: 'application/json' } });
                const donnees = reponse.ok ? await reponse.json() : { heures: [], jour: '' };
                this.heures = donnees.heures;
                this.jour = donnees.jour;
            } catch {
                this.heures = [];
            }
            this.charge = false;
        },
    }));
});
