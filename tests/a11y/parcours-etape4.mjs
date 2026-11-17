// Parcours de bout en bout de l'étape 4 (cahier M7, critère 5), avec captures et contrôle axe-core des états
// qu'on ne voit pas sur des données de démonstration (alerte d'horaire, proposition, motif de refus) :
// le propriétaire prend un rendez-vous un lundi (alerte → « je confirme »), propose une autre date en la
// choisissant parmi les heures libres, le client l'accepte ; un rendez-vous du jour paraît dans « la route du
// jour » et se termine avec le kilométrage et la vidange ; une réservation du client en attente est refusée avec
// un motif que le client lit.
// ⚠️ Le script MODIFIE la base locale : la sauvegarder avant, la restaurer après (voir la fiche de l'étape 4).
// Il suppose le jour où il tourne : un mardi à samedi avant 17 h (le rendez-vous « du jour » est pris à l'heure
// libre suivante). Comptes lus dans le .env. Usage : node tests/a11y/parcours-etape4.mjs <dossier-des-captures>
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const require = createRequire(import.meta.url);
let playwright;
try { playwright = require('playwright'); } catch { playwright = require('/opt/homebrew/lib/node_modules/playwright'); }
const axe = readFileSync(join(racine, 'node_modules', 'axe-core', 'axe.min.js'), 'utf8');
const env = Object.fromEntries(readFileSync(join(racine, '.env'), 'utf8').split('\n')
    .filter((l) => /^[A-Z_]+=/.test(l)).map((l) => { const i = l.indexOf('='); return [l.slice(0, i), l.slice(i + 1).replace(/^"|"$/g, '')]; }));
const base = 'http://127.0.0.1:8020';
const sortie = process.argv[2] || join(racine, 'storage', 'app', 'captures-etape4');
mkdirSync(sortie, { recursive: true });

let etape = 0;
const capture = async (page, nom) => { etape++; await page.screenshot({ path: join(sortie, `${String(etape).padStart(2, '0')}-${nom}.png`), fullPage: true }); };
const ok = (condition, message) => { if (!condition) { console.error('❌ ' + message); process.exitCode = 1; } else console.log('✅ ' + message); };
const texte = async (page) => (await page.textContent('main')).replace(/\s+/g, ' ');
const soumettre = (page, formulaire = 'main form') => Promise.all([page.waitForLoadState('load'), page.click(`${formulaire} button[type=submit]`)]);
const auditer = async (page, nom) => {
    await page.addScriptTag({ content: axe });
    const r = await page.evaluate(async () => await window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] } }));
    const deborde = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    ok(r.violations.length === 0 && !deborde, `axe ${nom} : ${r.violations.length} violation(s)${deborde ? ', débordement' : ''}`);
    for (const v of r.violations) console.log(`   · ${v.id} : ${v.help} — ${v.nodes[0]?.target.join(' ')}`);
};
const jour = (decalage) => { const d = new Date(); d.setDate(d.getDate() + decalage); return d.toISOString().slice(0, 10); };
const prochain = (isoJour) => { const d = new Date(); do { d.setDate(d.getDate() + 1); } while (d.getDay() !== isoJour % 7); return d.toISOString().slice(0, 10); };

async function connexion(navigateur, porte, viewport) {
    const contexte = await navigateur.newContext({ viewport, locale: 'fr-CA' });
    const page = await contexte.newPage();
    const garage = porte === 'garage';
    await page.goto(base + (garage ? '/garage/connexion' : '/connexion'));
    await page.fill('#champ-email', garage ? env.OWNER_EMAIL : 'client.demo@garagebosspam.test');
    await page.fill('#champ-password', garage ? env.OWNER_PASSWORD : env.CLIENT_DEMO_PASSWORD);
    await Promise.all([page.waitForURL(garage ? /\/garage$/ : /\/mon-espace$/), page.click('form button[type=submit]')]);
    return page;
}

const navigateur = await playwright.chromium.launch();
const bureau = { width: 1280, height: 900 };
const telephone = { width: 375, height: 812 };
const garage = await connexion(navigateur, 'garage', bureau);
const client = await connexion(navigateur, 'client', telephone);

// A. Le garage prend un rendez-vous un lundi (jour fermé) : alerte, puis « je confirme ».
await garage.goto(base + '/garage/rendez-vous/nouveau?q=client.demo');
await Promise.all([garage.waitForLoadState('load'), garage.click('main ul a[href*="client=CL-"]')]);
const lundi = prochain(1);
await garage.selectOption('#champ-service', 'changement-d-huile');
await garage.check('input[name=vehicule] >> nth=0');
await garage.fill('#champ-date', lundi);
await garage.dispatchEvent('#champ-date', 'change');
await garage.waitForTimeout(400);
ok((await texte(garage)).includes('Aucune heure libre ce jour-là'), 'aide : un lundi, aucune heure libre');
await garage.fill('#champ-heure', '10:00');
await soumettre(garage, 'main form');
ok((await texte(garage)).includes('Le garage est fermé le lundi.'), 'alerte « fermé le lundi », rien d\'enregistré');
await auditer(garage, 'formulaire avec alerte');
await capture(garage, 'garage-alerte-lundi');
await garage.check('input[name=forcer]');
await soumettre(garage, 'main form');
ok(/\/garage\/rendez-vous\/RDV-/.test(garage.url()) && (await texte(garage)).includes('Il est confirmé.'), 'confirmé : rendez-vous pris le lundi');
const rdvLundi = garage.url().split('/').pop();

// B. Proposer une autre date, choisie parmi les heures libres du jour.
const mercredi = prochain(3);
await garage.goto(base + `/garage/rendez-vous/${rdvLundi}/modifier`);
await garage.fill('#champ-date', mercredi);
await garage.dispatchEvent('#champ-date', 'change');
await garage.waitForSelector('main button[aria-pressed]');
await garage.click('main button[aria-pressed]:has-text("14 h")');
ok(await garage.inputValue('#champ-heure') === '14:00', 'aide : « 14 h » touché, l\'heure se remplit');
await garage.check('input[name=mode][value=proposer]');
await garage.fill('#champ-message', 'Je peux passer mercredi après-midi.');
await soumettre(garage, 'main form');
ok((await texte(garage)).includes('Autre date proposée au client'), 'proposition envoyée : les deux créneaux restent retenus');
await auditer(garage, 'fiche avec proposition');
await capture(garage, 'garage-proposition');

// C. Le client voit la proposition et l'accepte (téléphone).
await client.goto(base + '/mon-espace');
ok((await texte(client)).includes('Le garage vous propose une autre date'), 'client : bandeau sur le tableau de bord');
await client.goto(base + `/mon-espace/rendez-vous/${rdvLundi}`);
ok((await texte(client)).includes('Je peux passer mercredi après-midi.'), 'client : message du garage');
await auditer(client, 'client, proposition');
await capture(client, 'client-proposition');
await soumettre(client, `form[action$="/proposition/accepter"]`);
ok((await texte(client)).includes('votre rendez-vous est déplacé') && (await texte(client)).includes('14 h'), 'client : proposition acceptée, rendez-vous déplacé et confirmé');
await capture(client, 'client-proposition-acceptee');

// D. Un rendez-vous aujourd'hui, à l'heure libre suivante : « la route du jour », puis « terminé ».
await garage.goto(base + '/garage/rendez-vous/nouveau?q=client.demo');
await Promise.all([garage.waitForLoadState('load'), garage.click('main ul a[href*="client=CL-"]')]);
await garage.selectOption('#champ-service', 'changement-d-huile');
await garage.check('input[name=vehicule] >> nth=0');
await garage.fill('#champ-date', jour(0));
await garage.dispatchEvent('#champ-date', 'change');
await garage.waitForSelector('main button[aria-pressed]');
await garage.click('main button[aria-pressed] >> nth=0');
await soumettre(garage, 'main form');
ok((await texte(garage)).includes('Il est confirmé.'), 'rendez-vous du jour pris à la première heure libre');
const rdvJour = garage.url().split('/').pop();
const route = await navigateur.newContext({ viewport: telephone, locale: 'fr-CA', storageState: await garage.context().storageState() });
const garageTel = await route.newPage();
await garageTel.goto(base + '/garage');
ok((await texte(garageTel)).includes('La route du jour') && await garageTel.locator('main a:has-text("Itinéraire")').count() >= 1, 'route du jour : le rendez-vous et son itinéraire (téléphone)');
await auditer(garageTel, 'tableau de bord, route du jour');
await capture(garageTel, 'garage-route-du-jour');
await garageTel.goto(base + `/garage/rendez-vous/${rdvJour}`);
const kmAvant = Number((await texte(garageTel)).match(/Dernier relevé : ([\d  ]+) km/)?.[1].replace(/\D/g, '') ?? 0);
await garageTel.fill('#champ-kilometrage', String(kmAvant + 500));
ok(await garageTel.isChecked('input[type=checkbox][name=vidange]'), 'terminer : « vidange faite » coché pour un changement d\'huile');
await auditer(garageTel, 'fiche, terminer');
await capture(garageTel, 'garage-terminer');
await soumettre(garageTel, 'form[action$="/terminer"]');
ok((await texte(garageTel)).includes('le véhicule est à jour') && (await texte(garageTel)).includes('Terminé'), 'terminé : kilométrage et vidange enregistrés');

// E. Le client réserve un diagnostic (confirmation manuelle) : en attente.
await client.goto(base + '/mon-espace/rendez-vous/nouveau');
await client.check('input[name=service][value=diagnostic]');
await soumettre(client);
await client.check('input[name=vehicule]');
await soumettre(client, 'form:has(input[name=vehicule])');
await soumettre(client);
const jours = await client.$$eval('main ul a[href*="jour="]', (liens) => liens.map((l) => l.getAttribute('href')));
await client.goto(new URL(jours[Math.min(3, jours.length - 1)], base).href);
await client.check('input[name=debut] >> nth=0', { force: true });
await soumettre(client);
await soumettre(client, 'form[action$="/reservation"]');
ok((await texte(client)).includes('le garage va confirmer'), 'client : diagnostic réservé, en attente');
const rdvDiag = client.url().split('/').pop();

// F. « À traiter » : le garage refuse avec un motif, le client le lit.
await garage.goto(base + '/garage/a-traiter');
ok((await texte(garage)).includes(rdvDiag) && (await texte(garage)).includes('Nouvelle réservation'), 'à traiter : la réservation du client et sa raison');
await auditer(garage, 'à traiter');
await capture(garage, 'garage-a-traiter');
await garage.goto(base + `/garage/rendez-vous/${rdvDiag}`);
await garage.fill('#champ-motif_refus', 'Je ne fais pas de diagnostic ce jour-là, appelez-moi.');
await soumettre(garage, 'form[action$="/refuser"]');
ok((await texte(garage)).includes('refusé'), 'garage : refus avec motif');
await client.goto(base + `/mon-espace/rendez-vous/${rdvDiag}`);
ok((await texte(client)).includes('Je ne fais pas de diagnostic ce jour-là'), 'client : motif du refus affiché');
await auditer(client, 'client, refus avec motif');
await capture(client, 'client-refus');

await navigateur.close();
