// Photos d'iPhone (HEIC) converties en JPEG dans le navigateur avant l'envoi (leçon Nethairu) :
// le garage les voit ensuite sur n'importe quel appareil. Si la conversion échoue, le fichier part tel quel
// (le serveur accepte le HEIC et le propose au téléchargement).
const estHeic = (fichier) => /image\/hei[cf]/i.test(fichier.type) || /\.hei[cf]$/i.test(fichier.name);

async function convertir(fichier) {
    const { default: heic2any } = await import('heic2any');
    const resultat = await heic2any({ blob: fichier, toType: 'image/jpeg', quality: 0.85 });
    const blob = Array.isArray(resultat) ? resultat[0] : resultat;
    return new File([blob], fichier.name.replace(/\.hei[cf]$/i, '') + '.jpg', { type: 'image/jpeg' });
}

document.querySelectorAll('form[data-photos] input[type=file]').forEach((champ) => {
    const etat = document.createElement('p');
    etat.className = 'text-sm font-semibold text-texte-2';
    etat.setAttribute('aria-live', 'polite');
    champ.insertAdjacentElement('afterend', etat);

    champ.addEventListener('change', async () => {
        const fichiers = Array.from(champ.files || []);
        if (!fichiers.some(estHeic) || typeof DataTransfer === 'undefined') return;

        const bouton = champ.form.querySelector('[type=submit]');
        bouton?.setAttribute('disabled', '');
        etat.textContent = 'Préparation des photos iPhone…';

        const transfert = new DataTransfer();
        for (const fichier of fichiers) {
            try {
                transfert.items.add(estHeic(fichier) ? await convertir(fichier) : fichier);
            } catch {
                transfert.items.add(fichier);
            }
        }
        champ.files = transfert.files;
        etat.textContent = 'Photos prêtes.';
        bouton?.removeAttribute('disabled');
    });
});
