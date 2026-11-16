// Parcours de bout en bout de l'étape 1, avec captures d'écran (cahier § 9, critères 1, 2 et 8) :
// le propriétaire crée un client fictif → code → envoi par courriel (Mailpit) → le client active son compte
// → la fiche passe « Actif » → invitation d'un employé fictif (Mailpit) → journal.
// Prérequis : site sur http://127.0.0.1:8020 et Mailpit sur http://127.0.0.1:8025 (prévisualisations
// « garage-bosspam » et « mailpit »). Les comptes viennent du .env : aucun mot de passe n'est affiché.
// Usage : node tests/a11y/parcours-etape1.mjs <dossier-des-captures>
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync } from 'node:fs';
import { randomBytes } from 'node:crypto';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const require = createRequire(import.meta.url);
let playwright;
try { playwright = require('playwright'); } catch { playwright = require('/opt/homebrew/lib/node_modules/playwright'); }

const env = Object.fromEntries(readFileSync(join(racine, '.env'), 'utf8').split('\n')
    .filter((l) => /^[A-Z_]+=/.test(l)).map((l) => { const i = l.indexOf('='); return [l.slice(0, i), l.slice(i + 1).replace(/^"|"$/g, '')]; }));
const base = 'http://127.0.0.1:8020';
const mailpit = 'http://127.0.0.1:8025';
const sortie = process.argv[2] || join(racine, 'storage', 'app', 'captures-etape1');
mkdirSync(sortie, { recursive: true });

const suffixe = Date.now().toString(36);
const courrielClient = `parcours.${suffixe}@exemple.test`;
const courrielEmploye = `employe.${suffixe}@exemple.test`;
const motDePasseClient = randomBytes(12).toString('base64url'); // jamais affiché
let etape = 0;
const capture = async (page, nom) => { etape++; await page.screenshot({ path: join(sortie, `${String(etape).padStart(2, '0')}-${nom}.png`), fullPage: true }); };
const ok = (condition, message) => { if (!condition) { console.error('❌ ' + message); process.exitCode = 1; } else console.log('✅ ' + message); };

async function courrielPour(adresse) {
    for (let essai = 0; essai < 20; essai++) {
        const liste = await (await fetch(`${mailpit}/api/v1/search?query=${encodeURIComponent('to:' + adresse)}`)).json();
        if (liste.messages?.length) return liste.messages[0];
        await new Promise((r) => setTimeout(r, 300));
    }
    return null;
}

const navigateur = await playwright.chromium.launch();

// ---------- Propriétaire ----------
const garage = await navigateur.newContext({ viewport: { width: 1280, height: 900 }, locale: 'fr-CA' });
const pg = await garage.newPage();
await pg.goto(base + '/garage/connexion');
await pg.fill('#champ-email', env.OWNER_EMAIL);
await pg.fill('#champ-password', env.OWNER_PASSWORD);
await Promise.all([pg.waitForURL(/\/garage$/), pg.click('form button[type=submit]')]);
await capture(pg, 'tableau-de-bord');

await pg.goto(base + '/garage/clients/nouveau');
await pg.fill('#champ-first_name', 'Parcours');
await pg.fill('#champ-last_name', 'Vérification');
await pg.fill('#champ-email', courrielClient);
await pg.fill('#champ-phone', '(514) 555 0190');
await pg.fill('#champ-address_line', '1200, rue Beaubien Est');
await pg.fill('#champ-city', 'Montréal');
await pg.fill('#champ-postal_code', 'h2s1t1');
await pg.fill('#champ-internal_notes', 'Client fictif créé par le script de vérification.');
await Promise.all([pg.waitForURL(/\/garage\/clients\/CL-[0-9A-Z]{6}$/), pg.click('main form button[type=submit]')]);
const ficheUrl = pg.url();
const code = (await pg.textContent('p.font-mono')).trim();
ok(/^BP-[0-9A-Z]{4}-[0-9A-Z]{4}$/.test(code), `fiche créée (${ficheUrl.replace(base, '')}), code au bon format`);
ok((await pg.textContent('main')).includes('514-555-0190') && (await pg.textContent('main')).includes('H2S 1T1'), 'téléphone et code postal remis en forme');
await capture(pg, 'fiche-client-nouveau-code');

await Promise.all([pg.waitForLoadState('networkidle'), pg.click('form[action$="/envoyer-acces"] button')]);
ok((await pg.textContent('[role=status]'))?.includes(courrielClient), 'message « Courriel envoyé »');
await capture(pg, 'fiche-courriel-envoye');

const courriel = await courrielPour(courrielClient);
ok(!!courriel, 'courriel d\'accès reçu dans Mailpit');
if (courriel) {
    const detail = await (await fetch(`${mailpit}/api/v1/message/${courriel.ID}`)).json();
    ok(detail.Text.includes(code), 'le courriel contient le code');
    ok(!/https?:\/\/\S*BP-/.test(detail.Text), 'le code n\'est dans aucune adresse du courriel');
    ok(!/Hello|Regards|trouble clicking/.test(detail.Text), 'aucun texte anglais dans le courriel');
    const vue = await garage.newPage();
    await vue.goto(`${mailpit}/view/${courriel.ID}.html`);
    await capture(vue, 'courriel-acces-client');
    await vue.close();
}

// ---------- Client (autre navigateur, téléphone) ----------
const tel = await navigateur.newContext({ viewport: { width: 375, height: 812 }, locale: 'fr-CA', isMobile: true });
const pc = await tel.newPage();
await pc.goto(base + '/activer');
await pc.fill('#champ-code', code.toLowerCase().replaceAll('-', ' '));
await capture(pc, 'activation-1-code');
await Promise.all([pc.waitForURL(/\/activer\/compte$/), pc.click('main form button[type=submit]')]);
ok((await pc.textContent('main')).includes('p•••@e•••.test'), 'courriel masqué à l\'étape 2');
await pc.fill('#champ-email', courrielClient.toUpperCase());
await pc.fill('#champ-password', motDePasseClient);
await pc.fill('#champ-password_confirmation', motDePasseClient);
await pc.check('input[name=consentement]');
await capture(pc, 'activation-2-mot-de-passe');
await Promise.all([pc.waitForURL(/\/mon-espace$/), pc.click('main form button[type=submit]')]);
ok((await pc.textContent('main')).includes('Bienvenue'), 'compte activé, client dans son espace');
await capture(pc, 'espace-client');

// Le code ne sert plus
const visiteur = await navigateur.newContext({ viewport: { width: 375, height: 812 }, locale: 'fr-CA' });
const pv = await visiteur.newPage();
await pv.goto(base + '/activer');
await pv.fill('#champ-code', code);
await pv.click('main form button[type=submit]');
await pv.waitForLoadState('networkidle');
ok(pv.url().endsWith('/activer') && (await pv.textContent('main')).includes('Ce code ne fonctionne pas'), 'le code déjà utilisé est refusé');
await capture(pv, 'code-deja-utilise');

// ---------- Retour côté garage ----------
await pg.goto(ficheUrl);
ok((await pg.textContent('main')).includes('Compte activé le'), 'la fiche affiche « Compte activé »');
ok((await pg.textContent('main')).includes('a activé son compte avec son code'), 'l\'historique de la fiche montre l\'activation');
await capture(pg, 'fiche-client-active');

await pg.goto(base + '/garage/employes/nouveau');
await pg.fill('#champ-name', 'Employé Vérification');
await pg.fill('#champ-email', courrielEmploye);
await pg.check('input[value=clients]');
await pg.check('input[value=rendez_vous]');
await Promise.all([pg.waitForURL(/\/garage\/employes$/), pg.click('main form button[type=submit]')]);
ok((await pg.textContent('main')).includes('Invitation envoyée'), 'employé invité');
await capture(pg, 'employes');
const invitation = await courrielPour(courrielEmploye);
ok(!!invitation, 'courriel d\'invitation reçu dans Mailpit');
if (invitation) {
    const vue = await garage.newPage();
    await vue.goto(`${mailpit}/view/${invitation.ID}.html`);
    await capture(vue, 'courriel-invitation-employe');
    await vue.close();
}

await pg.goto(base + '/garage/journal');
await capture(pg, 'journal');

// Téléphone : fiche du client et menu du garage
const telGarage = await navigateur.newContext({ viewport: { width: 375, height: 812 }, locale: 'fr-CA', isMobile: true, storageState: await garage.storageState() });
const pt = await telGarage.newPage();
await pt.goto(base + '/garage/clients');
await capture(pt, 'telephone-liste-clients');
await pt.goto(base + '/garage/clients?statut=invite');
const ficheInvite = await pt.getAttribute('main ul a[href*="/garage/clients/CL-"]', 'href');
await pt.goto(ficheInvite);
await capture(pt, 'telephone-fiche-invite');

await navigateur.close();
console.log(`\nCaptures dans ${sortie}`);
