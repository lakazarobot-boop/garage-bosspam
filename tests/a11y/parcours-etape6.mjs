// Parcours de bout en bout de l'étape 6 (cahier M12, Loi 25), avec captures et contrôle axe-core : les courriels
// partent VRAIMENT (vérifiés dans Mailpit : destinataire, sujet, lien, adresse de réponse), la cloche les montre,
// le client télécharge ses données et demande la suppression de son compte (puis l'annule), la page
// « Conservation » et la politique de confidentialité s'affichent ; le lien d'arrêt des rappels de vidange marche pour
// un client connecté (revue Pat, étape 6, D1).
// ⚠️ Le script MODIFIE la base locale (une demande, un rendez-vous) et VIDE la boîte Mailpit : sauvegarder la base
// avant, la restaurer après (voir la fiche de l'étape 6). Prérequis : prévisualisations « garage-bosspam » (8020) et
// « mailpit » (8025). Usage : node tests/a11y/parcours-etape6.mjs <dossier-des-captures>
import { execFileSync } from 'node:child_process';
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
const mailpit = 'http://127.0.0.1:8025/api/v1';
const sortie = process.argv[2] || join(racine, 'storage', 'app', 'captures-etape6');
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
// Courriels reçus par Mailpit : on attend qu'ils arrivent (ils partent APRÈS la réponse).
const courriels = async () => (await (await fetch(`${mailpit}/messages`)).json()).messages ?? [];
const attendre = async (sujet, destinataire) => {
    for (let i = 0; i < 40; i++) {
        const m = (await courriels()).find((c) => c.Subject.includes(sujet) && c.To.some((t) => t.Address === destinataire));
        if (m) return (await fetch(`${mailpit}/message/${m.ID}`)).json();
        await new Promise((r) => setTimeout(r, 250));
    }
    return null;
};
const connexion = async (navigateur, porte, viewport) => {
    const page = await (await navigateur.newContext({ viewport, locale: 'fr-CA', acceptDownloads: true })).newPage();
    const garage = porte === 'garage';
    await page.goto(base + (garage ? '/garage/connexion' : '/connexion'));
    await page.fill('#champ-email', garage ? env.OWNER_EMAIL : 'client.demo@garagebosspam.test');
    await page.fill('#champ-password', garage ? env.OWNER_PASSWORD : env.CLIENT_DEMO_PASSWORD);
    await Promise.all([page.waitForURL(garage ? /\/garage$/ : /\/mon-espace$/), page.click('form button[type=submit]')]);
    return page;
};

await fetch(`${mailpit}/messages`, { method: 'DELETE' });
const navigateur = await playwright.chromium.launch();

// 1. Un visiteur envoie une demande : accusé à lui, avis au garage (n° 1).
const visiteur = await (await navigateur.newContext({ viewport: { width: 375, height: 812 }, locale: 'fr-CA' })).newPage();
await visiteur.goto(base + '/demande');
await visiteur.fill('#champ-first_name', 'Léa');
await visiteur.fill('#champ-last_name', 'Parcours');
await visiteur.fill('#champ-email', 'lea.parcours@exemple.test');
await visiteur.fill('#champ-phone', '514-555-0198');
await visiteur.fill('#champ-city', 'Montréal');
await visiteur.selectOption('#champ-preferred_period', { index: 1 });
await visiteur.check('input[name=consentement]');
await soumettre(visiteur, 'form[action$="/demande"]');
const accuse = await attendre('Demande reçue', 'lea.parcours@exemple.test');
ok(accuse && accuse.HTML.includes('Nous avons bien reçu votre demande'), 'n° 1 : accusé de réception au visiteur, reçu dans Mailpit');
ok(accuse && (accuse.ReplyTo ?? []).length === 1, 'n° 1 : on répond à la boîte du garage (Reply-To)');
ok(Boolean(await attendre('Nouvelle demande du site', env.OWNER_EMAIL)), 'n° 1 : avis au garage (propriétaire)');

// 2. Le client réserve un diagnostic (confirmation manuelle) : « bien reçu » à lui, « à confirmer » au garage (n° 4).
const client = await connexion(navigateur, 'client', { width: 375, height: 812 });
await client.goto(base + '/mon-espace/rendez-vous/nouveau');
await client.check('input[name=service][value=diagnostic]');
await soumettre(client);
await client.check('input[name=vehicule]');
await soumettre(client, 'form:has(input[name=vehicule])');
await soumettre(client);
const jours = await client.$$eval('main ul a[href*="jour="]', (liens) => liens.map((l) => l.getAttribute('href')));
await client.goto(new URL(jours[Math.min(2, jours.length - 1)], base).href);
await client.check('input[name=debut] >> nth=0', { force: true });
await soumettre(client);
await soumettre(client, 'form[action$="/reservation"]');
const rdv = client.url().split('/').pop();
const recu = await attendre('Demande de rendez-vous reçue', 'client.demo@garagebosspam.test');
ok(recu && recu.HTML.includes(`/mon-espace/rendez-vous/${rdv}`), 'n° 4 : « demande reçue » au client, avec le lien vers son rendez-vous');
ok(Boolean(await attendre('Rendez-vous à confirmer', env.OWNER_EMAIL)), 'n° 4 : « à confirmer » au garage');

// 3. Le garage accepte depuis « À traiter » : « confirmé » au client (n° 5) ; la cloche du garage montre les avis.
const garage = await connexion(navigateur, 'garage', { width: 1280, height: 900 });
ok(((await garage.textContent('#menu-garage')) ?? '').replace(/\s+/g, ' ').match(/Avis \d+ non lus?/) !== null, 'cloche du garage : nombre de non-lus dans le menu');
await garage.goto(base + '/garage/a-traiter');
await soumettre(garage, `form[action$="/rendez-vous/${rdv}/accepter"]`);
const confirme = await attendre('Rendez-vous confirmé', 'client.demo@garagebosspam.test');
ok(confirme && !/note/i.test(confirme.Text ?? ''), 'n° 5 : « confirmé » au client, sans note interne');
await garage.goto(base + '/garage/avis');
ok((await texte(garage)).includes('Rendez-vous à confirmer') && (await texte(garage)).includes('Nouvelle demande du site'), 'cloche du garage : les avis, marqués « Nouveau »');
await auditer(garage, 'cloche du garage');
await capture(garage, 'garage-avis');

// 4. La cloche du client.
await client.goto(base + '/mon-espace/avis');
ok((await texte(client)).includes('Rendez-vous confirmé'), 'cloche du client : « Rendez-vous confirmé »');
await auditer(client, 'cloche du client');
await capture(client, 'client-avis');

// 5. Loi 25 : mes données (page et fichier JSON), demande de suppression, puis annulation.
await client.goto(base + '/mon-espace/profil/donnees');
ok((await texte(client)).includes('Démo') && !(await texte(client)).toLowerCase().includes('notes internes'), 'mes données : la page lisible, sans notes internes');
await auditer(client, 'mes données');
await capture(client, 'client-mes-donnees');
await client.goto(base + '/mon-espace/profil');
const [telechargement] = await Promise.all([client.waitForEvent('download'), client.click('a[href$="/profil/donnees.json"]')]);
const json = JSON.parse(readFileSync(await telechargement.path(), 'utf8'));
ok(json.profil?.courriel === 'client.demo@garagebosspam.test' && json.rendez_vous.length >= 2 && !JSON.stringify(json).includes('notes_internes'), 'mes données : fichier JSON téléchargé, complet pour le client, sans notes internes');
await client.fill('#champ-mot_de_passe_suppression', env.CLIENT_DEMO_PASSWORD);
await soumettre(client, 'form[action$="/profil/suppression"]');
ok((await texte(client)).includes('Suppression demandée le'), 'suppression demandée : date limite affichée, annulable');
ok(Boolean(await attendre('Demande de suppression de compte', env.OWNER_EMAIL)), 'suppression demandée : avis au propriétaire (responsable)');
await auditer(client, 'profil, suppression demandée');
await capture(client, 'client-suppression-demandee');
await garage.goto(base + '/garage/conservation');
ok((await texte(garage)).includes('suppression demandée le'), 'conservation : la suppression demandée paraît, avec sa date limite');
await auditer(garage, 'conservation');
await capture(garage, 'garage-conservation');
await soumettre(client, 'form[action$="/profil/suppression"]:has(input[name=_method][value=DELETE])');
ok((await texte(client)).includes('votre compte est gardé'), 'suppression annulée : le compte est gardé');

// 6. La politique de confidentialité.
await visiteur.goto(base + '/confidentialite');
ok((await texte(visiteur)).includes('mois sans aucune activité') && (await texte(visiteur)).includes('Commission d\'accès à l\'information'), 'politique de confidentialité : durées et recours');
await auditer(visiteur, 'politique de confidentialité');
await capture(visiteur, 'politique');

// 7. Revue Pat (D1) : le lien signé d'un rappel de vidange, ouvert par le client CONNECTÉ (le cas qui échouait) :
// une confirmation, un bouton, et les rappels s'arrêtent. Le lien est signé par l'application elle-même (tinker).
await client.goto(base + '/mon-espace/vehicules');
const vehicule = (await client.getAttribute('main a[href*="/mon-espace/vehicules/VH-"]', 'href')).split('/').pop();
await client.goto(base + `/mon-espace/vehicules/${vehicule}/modifier`);
await client.check('input[type=checkbox][name=oil_reminders_enabled]');
await soumettre(client, 'form:has(input[name=oil_reminders_enabled])');
const lienArret = execFileSync('php', ['artisan', 'tinker', '--execute', `echo URL::signedRoute('rappels-vidange.arreter', ['vehicule' => '${vehicule}']);`], { cwd: racine, encoding: 'utf8' }).trim();
await client.goto(lienArret);
ok((await texte(client)).includes('Arrêter les rappels de vidange ?'), 'arrêt des rappels (D1) : connecté, le lien ouvre une confirmation, sans rien couper');
await auditer(client, 'arrêt des rappels de vidange');
await capture(client, 'arret-rappels-confirmation');
await soumettre(client);
ok((await texte(client)).includes('plus de rappel de vidange'), 'arrêt des rappels (D1) : le bouton les arrête');
await client.goto(base + `/mon-espace/vehicules/${vehicule}`);
ok((await texte(client)).includes('Rappel par courriel : non'), 'arrêt des rappels (D1) : la fiche du véhicule le confirme');

await navigateur.close();
