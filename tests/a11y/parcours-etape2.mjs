// Parcours de bout en bout de l'étape 2, avec captures d'écran (cahier § 9, critères 7, 8 et 13) :
// le propriétaire règle le prix et la durée d'un service, suspend les pneus, change l'ordre, active les taxes et
// les frais hors île (l'exemple d'estimation suit), teste deux adresses, confirme des heures avec une pause, bloque
// puis débloque des périodes ; l'employé de démonstration (Calendrier) atteint les fermetures, pas les paramètres.
// ⚠️ Le script MODIFIE la base locale : sauvegarder puis restaurer services, settings, working_hours,
// blocked_periods et activity_logs autour de son passage (voir la fiche de l'étape 2, § Vérifications).
// Prérequis : site sur http://127.0.0.1:8020. Les comptes viennent du .env : aucun mot de passe n'est affiché.
// Usage : node tests/a11y/parcours-etape2.mjs <dossier-des-captures>
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const require = createRequire(import.meta.url);
let playwright;
try { playwright = require('playwright'); } catch { playwright = require('/opt/homebrew/lib/node_modules/playwright'); }

const env = Object.fromEntries(readFileSync(join(racine, '.env'), 'utf8').split('\n')
    .filter((l) => /^[A-Z_]+=/.test(l)).map((l) => { const i = l.indexOf('='); return [l.slice(0, i), l.slice(i + 1).replace(/^"|"$/g, '')]; }));
const base = 'http://127.0.0.1:8020';
const sortie = process.argv[2] || join(racine, 'storage', 'app', 'captures-etape2');
mkdirSync(sortie, { recursive: true });

let etape = 0;
const capture = async (page, nom) => { etape++; await page.screenshot({ path: join(sortie, `${String(etape).padStart(2, '0')}-${nom}.png`), fullPage: true }); };
const ok = (condition, message) => { if (!condition) { console.error('❌ ' + message); process.exitCode = 1; } else console.log('✅ ' + message); };
const jour = (decalage) => { const d = new Date(); d.setDate(d.getDate() + decalage); return d.toLocaleDateString('sv-SE'); };
const apparait = (page, selecteur) => page.waitForSelector(selecteur, { state: 'visible', timeout: 3000 }).then(() => true, () => false);
const texte = async (page) => (await page.textContent('main')).replace(/ /g, ' ');

const navigateur = await playwright.chromium.launch();

// ---------- Propriétaire ----------
const garage = await navigateur.newContext({ viewport: { width: 1280, height: 900 }, locale: 'fr-CA' });
const pg = await garage.newPage();
await pg.goto(base + '/garage/connexion');
await pg.fill('#champ-email', env.OWNER_EMAIL);
await pg.fill('#champ-password', env.OWNER_PASSWORD);
await Promise.all([pg.waitForURL(/\/garage$/), pg.click('form button[type=submit]')]);
ok((await texte(pg)).includes('Avant d\'ouvrir les réservations'), 'tableau de bord : carte « Avant d\'ouvrir les réservations »');
await capture(pg, 'tableau-de-bord-a-regler');

await pg.goto(base + '/garage/services');
ok((await texte(pg)).includes('5 services actifs n\'affichent aucun prix'), 'services de départ : aucun prix affiché');
await capture(pg, 'services-depart');

// Critère 13 : prix et durée d'un service
await pg.goto(base + '/garage/services/changement-d-huile/modifier');
await pg.check('input[name=price_type][value=a_partir_de]');
await pg.fill('#champ-prix', '95');
await pg.selectOption('#champ-duration_minutes', '45');
await pg.check('input[type=checkbox][name=show_price]');
await capture(pg, 'service-huile-formulaire');
await Promise.all([pg.waitForURL(/\/garage\/services$/), pg.click('form[action$="/services/changement-d-huile"] button[type=submit]')]);
let page = await texte(pg);
ok(page.includes('À partir de 95,00 $') && page.includes('45 min, puis 30 min de route'), 'huile : « À partir de 95,00 $ », 45 min');

// « Sur soumission » cache le champ du montant
await pg.goto(base + '/garage/services/changement-de-pneus/modifier');
await pg.check('input[name=price_type][value=sur_soumission]');
ok(!(await pg.isVisible('#champ-prix')), 'sur soumission : le champ du montant disparaît');
await pg.fill('#champ-suspended_until', jour(120));
await pg.fill('#champ-suspension_message', 'Les changements de pneus reprennent au printemps.');
await Promise.all([pg.waitForURL(/\/garage\/services$/), pg.click('form[action$="/services/changement-de-pneus"] button[type=submit]')]);
ok((await texte(pg)).includes('Suspendu jusqu'), 'pneus : suspendus jusqu\'à la date choisie');

// Ordre : Diagnostic monte d'un rang
await Promise.all([pg.waitForLoadState('load'), pg.click('form[action$="/services/diagnostic/monter"] button')]);
const ordre = await pg.$$eval('main ol > li h2', (titres) => titres.map((t) => t.textContent.trim()));
ok(ordre[3] === 'Diagnostic' && ordre[4] === 'Changement de freins', 'Diagnostic monté au 4e rang');
await capture(pg, 'services-regles');

// Critère 13 : taxes et frais ; l'exemple d'estimation suit
await pg.goto(base + '/garage/parametres/frais-et-taxes');
ok(!(await pg.isVisible('#champ-tps_taux')), 'taxes non perçues : les taux sont masqués');
await pg.check('input[type=checkbox][name=taxes_actives]');
ok(await apparait(pg, '#champ-tps_taux'), 'cocher les taxes fait apparaître les taux');
await pg.fill('#champ-frais_hors_ile', '75');
await Promise.all([pg.waitForLoadState('load'), pg.click('form[action$="/frais-et-taxes"] button[type=submit]')]);
page = await texte(pg);
ok(page.includes('modifications enregistrées') && page.includes('TPS (5 %)') && page.includes('201,21 $'), 'estimation : 100 $ + 75 $ + TPS + TVQ = 201,21 $');

// Critère 7 : zone et frais d'une adresse
await pg.fill('#champ-test_code_postal', 'h7n 1a1');
await Promise.all([pg.waitForLoadState('load'), pg.click('form[action$="/tester"] button[type=submit]')]);
ok((await pg.textContent('[role=status]:has-text("H7N")')).replace(/ /g, ' ').includes('Hors de l\'île : frais de déplacement de 75,00 $'), 'H7N 1A1 (Laval) → hors de l\'île, 75,00 $');
await capture(pg, 'frais-taxes-estimation-test-adresse');
await pg.fill('#champ-test_code_postal', '');
await pg.fill('#champ-test_ville', 'Pointe-Claire');
await Promise.all([pg.waitForLoadState('load'), pg.click('form[action$="/tester"] button[type=submit]')]);
ok((await pg.textContent('[role=status]:has-text("Pointe-Claire")')).includes('déplacement gratuit'), 'Pointe-Claire (ville seule) → déplacement gratuit');

await pg.goto(base + '/garage/services');
ok((await texte(pg)).includes('À partir de 95,00 $ avant taxes'), 'services : le prix devient « avant taxes »');

// Critère 13 : heures, avec une pause le mardi
await pg.goto(base + '/garage/parametres/heures');
ok((await texte(pg)).includes('Heures provisoires'), 'heures : bandeau « provisoires »');
await pg.fill('#heure-2-0-fin', '12:00');
await pg.fill('#heure-2-1-debut', '13:00');
await pg.fill('#heure-2-1-fin', '18:00');
await pg.check('input[type=checkbox][name="jours[7][ouvert]"]');
ok(await apparait(pg, '#heure-7-0-debut'), 'cocher « Ouvert le dimanche » fait apparaître ses heures');
await pg.fill('#heure-7-0-debut', '10:00');
await pg.fill('#heure-7-0-fin', '14:00');
await Promise.all([pg.waitForLoadState('load'), pg.click('form[action$="/parametres/heures"] button[type=submit]')]);
page = await texte(pg);
ok(page.includes('Heures d\'ouverture enregistrées') && page.includes('Confirmées le'), 'heures enregistrées et confirmées');
await capture(pg, 'heures-confirmees');
await pg.goto(base + '/garage/parametres');
page = await texte(pg);
ok(page.includes('8 h à 12 h et 13 h à 18 h') && page.includes('10 h à 14 h') && !page.includes('Heures provisoires'), 'vue d\'ensemble : pause du mardi, dimanche ouvert');
await capture(pg, 'parametres-vue-ensemble');

// Erreur de saisie : fermeture avant l'ouverture
await pg.goto(base + '/garage/parametres/heures');
await pg.fill('#heure-3-0-debut', '18:00');
await pg.fill('#heure-3-0-fin', '08:00');
await Promise.all([pg.waitForLoadState('load'), pg.click('form[action$="/parametres/heures"] button[type=submit]')]);
ok((await texte(pg)).includes('Mercredi : la fermeture (8 h) doit venir après l\'ouverture (18 h).'), 'heures impossibles : message clair sur le bon jour');
await capture(pg, 'heures-erreur');

// Fermetures : des journées, puis une plage d'heures ; débloquer la plage
await pg.goto(base + '/garage/fermetures');
await pg.fill('#champ-date_debut', jour(20));
await pg.fill('#champ-date_fin', jour(24));
await pg.fill('#champ-reason', 'Vacances (essai du script)');
await Promise.all([pg.waitForLoadState('load'), pg.click('form[action$="/fermetures"] button[type=submit]')]);
ok((await texte(pg)).includes('Période bloquée : Du '), 'journées bloquées');
await pg.check('input[name=type][value=plage]');
await pg.fill('#champ-date', jour(3));
await pg.fill('#champ-heure_debut', '13:00');
await pg.fill('#champ-heure_fin', '17:00');
await pg.fill('#champ-reason', 'Journée chargée (essai du script)');
await Promise.all([pg.waitForLoadState('load'), pg.click('form[action$="/fermetures"] button[type=submit]')]);
ok((await texte(pg)).includes('de 13 h à 17 h'), 'plage d\'heures bloquée');
await capture(pg, 'fermetures');
await Promise.all([pg.waitForLoadState('load'), pg.click('li:has-text("de 13 h à 17 h") form button[type=submit]')]);
ok((await texte(pg)).includes('Période débloquée'), 'plage débloquée');

await pg.goto(base + '/garage/journal?categorie=parametres');
page = await texte(pg);
ok(page.includes('a modifié les heures d\'ouverture') && page.includes('a bloqué une période') && !page.includes('essai du script'), 'journal : heures et fermetures, sans le motif');
await capture(pg, 'journal-parametres');

// Téléphone
const mobile = await navigateur.newContext({ viewport: { width: 390, height: 844 }, locale: 'fr-CA', storageState: await garage.storageState() });
const pm = await mobile.newPage();
for (const [chemin, nom] of [['/garage/services', 'services'], ['/garage/parametres/heures', 'heures'], ['/garage/parametres/frais-et-taxes', 'frais-taxes']]) {
    await pm.goto(base + chemin);
    const deborde = await pm.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    ok(!deborde, `téléphone ${chemin} : aucun défilement horizontal`);
    await capture(pm, 'telephone-' + nom);
}

// ---------- Employé de démonstration (Demandes et rendez-vous + Calendrier) ----------
const employe = await navigateur.newContext({ viewport: { width: 1280, height: 900 }, locale: 'fr-CA' });
const pe = await employe.newPage();
await pe.goto(base + '/garage/connexion');
await pe.fill('#champ-email', 'employe@garagebosspam.test');
await pe.fill('#champ-password', env.EMPLOYE_DEMO_PASSWORD);
await Promise.all([pe.waitForURL(/\/garage$/), pe.click('form button[type=submit]')]);
ok(!(await pe.isVisible('nav a[href$="/garage/parametres"]')), 'employé : « Paramètres » absent du menu');
const refus = await pe.goto(base + '/garage/parametres/frais-et-taxes');
ok(refus.status() === 403, 'employé : adresse directe des paramètres refusée (403)');
const fermetures = await pe.goto(base + '/garage/fermetures');
ok(fermetures.status() === 200 && !(await pe.isVisible('nav[aria-label="Sections des paramètres"]')), 'employé Calendrier : fermetures accessibles, sans le sous-menu des paramètres');
await capture(pe, 'employe-fermetures');

await navigateur.close();
console.log(`\nCaptures : ${sortie}`);
