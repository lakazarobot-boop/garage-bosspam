// Parcours de bout en bout de l'étape 3, avec captures d'écran (cahier § 9, critères 3, 4, 6, 7, 9, 10 et 11) :
// le client de démonstration ajoute un véhicule et une photo, réserve en 5 étapes (téléphone), modifie puis annule ;
// deux sessions confirment le MÊME créneau en même temps (une seule réussit) ; un visiteur envoie une demande que le
// propriétaire convertit en client.
// ⚠️ Le script MODIFIE la base locale : la sauvegarder avant, la restaurer après (voir la fiche de l'étape 3).
// Prérequis : prévisualisations « garage-bosspam » (8020) et « garage-bosspam-parallele » (8021, 4 processus PHP,
// pour que les deux confirmations simultanées s'exécutent vraiment en parallèle). Comptes lus dans le .env.
// Usage : node tests/a11y/parcours-etape3.mjs <dossier-des-captures>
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
const parallele = 'http://127.0.0.1:8021';
const sortie = process.argv[2] || join(racine, 'storage', 'app', 'captures-etape3');
mkdirSync(sortie, { recursive: true });

let etape = 0;
const capture = async (page, nom) => { etape++; await page.screenshot({ path: join(sortie, `${String(etape).padStart(2, '0')}-${nom}.png`), fullPage: true }); };
const ok = (condition, message) => { if (!condition) { console.error('❌ ' + message); process.exitCode = 1; } else console.log('✅ ' + message); };
const texte = async (page) => (await page.textContent('main')).replace(/ /g, ' ');
const soumettre = (page, formulaire = 'main form') => Promise.all([page.waitForLoadState('load'), page.click(`${formulaire} button[type=submit]`)]);
// Petite image PNG (1×1) pour les envois de photos.
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');

async function connexionClient(contexte, adresse = base) {
    const page = await contexte.newPage();
    await page.goto(adresse + '/connexion');
    await page.fill('#champ-email', 'client.demo@garagebosspam.test');
    await page.fill('#champ-password', env.CLIENT_DEMO_PASSWORD);
    await Promise.all([page.waitForURL(/\/mon-espace$/), page.click('form button[type=submit]')]);
    return page;
}

/** Remplit les étapes 1 à 4 ; s'arrête au récapitulatif. Rend l'heure choisie (« 2026-11-18 10:00 »). */
async function preparer(page, adresse, { service = 'changement-d-huile', creneau = 0, laval = false, jour = 2 } = {}) {
    await page.goto(adresse + '/mon-espace/rendez-vous/nouveau');
    await page.check(`input[name=service][value=${service}]`);
    await soumettre(page);
    await page.check('input[name=vehicule]');
    await soumettre(page, 'form:has(input[name=vehicule])');
    if (laval) {
        await page.fill('#champ-address_line', '1, boulevard Saint-Martin Ouest');
        await page.fill('#champ-city', 'Laval');
        await page.fill('#champ-postal_code', 'h7n 1a1');
    }
    await soumettre(page);
    // Le « jour »-ième jour qui a des heures libres (2 = le troisième : au-delà des 48 h de modification).
    const jours = await page.$$eval('main ul a[href*="jour="]', (liens) => liens.map((l) => l.getAttribute('href')));
    await page.goto(new URL(jours[Math.min(jour, jours.length - 1)], adresse).href);
    const heures = await page.$$eval('input[name=debut]', (champs) => champs.map((c) => c.value));
    await page.check(`input[name=debut][value="${heures[creneau]}"]`, { force: true });
    await soumettre(page);
    return heures[creneau];
}

const navigateur = await playwright.chromium.launch();

// ---------- Client, au téléphone ----------
const telephone = await navigateur.newContext({ viewport: { width: 390, height: 844 }, locale: 'fr-CA' });
const pc = await connexionClient(telephone);
ok((await texte(pc)).includes('Prochain rendez-vous'), 'tableau de bord du client');
await capture(pc, 'client-tableau-de-bord');

await pc.goto(base + '/mon-espace/vehicules/nouveau');
await pc.fill('#champ-make', 'Kia');
await pc.fill('#champ-model', 'Soul');
await pc.fill('#champ-mileage', '120 300');
await pc.fill('#champ-oil_last_change_km', '119 000');
await pc.fill('#champ-tire_size', '205 60 16');
await soumettre(pc);
ok((await texte(pc)).includes('Kia Soul') && (await texte(pc)).includes('205/60R16'), 'véhicule ajouté, dimension des pneus remise en forme');
await pc.setInputFiles('#champ-photos', { name: 'voyant.png', mimeType: 'image/png', buffer: png });
await soumettre(pc, 'form[data-photos]');
ok((await pc.$$('main img[alt^="Photo du véhicule"]')).length === 1, 'photo ajoutée et affichée (servie après contrôle d\'accès)');
await capture(pc, 'client-vehicule');

const choisi = await preparer(pc, base, { laval: true });
let page = await texte(pc);
ok(page.includes('Hors de l\'île : frais de déplacement de') && page.includes('Estimation — paiement sur place'), 'critère 7 : récapitulatif hors de l\'île avec frais, estimation sans paiement en ligne');
await capture(pc, 'client-recapitulatif');
await soumettre(pc, 'form[action$="/reservation"]');
ok((await texte(pc)).includes('confirmé'), `critère 4 : changement d'huile (automatique) confirmé tout de suite (${choisi})`);
const ficheRdv = pc.url();
await capture(pc, 'client-rendez-vous-confirme');

await pc.goto(ficheRdv + '/modifier');
await pc.goto(base + '/mon-espace/reservation/date?jour=' + choisi.slice(0, 10));
const heures = await pc.$$eval('input[name=debut]', (champs) => champs.map((c) => c.value));
await pc.check(`input[name=debut][value="${heures.find((h) => h !== choisi)}"]`, { force: true });
await soumettre(pc);
await soumettre(pc, 'form[action$="/reservation"]');
ok((await texte(pc)).includes('repasse en attente') && (await texte(pc)).includes('En attente'), 'critère 6 : modification à plus de 48 h → en attente');
await Promise.all([pc.waitForLoadState('load'), pc.click('form[action$="/annuler"] button')]);
ok((await texte(pc)).includes('Rendez-vous annulé'), 'annulation à plus de 48 h');
await capture(pc, 'client-annule');

// Critère 3 : le jour fermé (lundi) n'est pas cliquable.
await preparer(pc, base, { service: 'diagnostic' });
await pc.goto(base + '/mon-espace/reservation/date');
const fermes = await pc.$$eval('main ul li span.line-through', (j) => j.map((x) => x.textContent.trim()));
ok(fermes.some((j) => /^Lun/.test(j)) && fermes.some((j) => /^Dim/.test(j)), 'critère 3 : lundis et dimanches barrés, non cliquables');
await capture(pc, 'client-choix-date');
await pc.goto(base + '/mon-espace/reservation/recapitulatif');
await soumettre(pc, 'form[action$="/reservation"]');
ok((await texte(pc)).includes('le garage va confirmer'), 'critère 4 : diagnostic (manuel) en attente');
const diagnostic = pc.url();

// Critère 9 : la référence d'un autre client donne 404.
const refus = await pc.goto(base + '/mon-espace/rendez-vous/RDV-ZZZZZZ');
ok(refus.status() === 404, 'critère 9 : référence inconnue ou d\'un autre client → 404');

// Depuis le plafond de 3 rendez-vous à venir (D28, 2026-11-17), le diagnostic est annulé avant la course : sinon la
// seconde session serait arrêtée par le plafond AVANT le contrôle du créneau, et le critère 10 ne serait pas éprouvé.
await pc.goto(diagnostic);
await Promise.all([pc.waitForLoadState('load'), pc.click('form[action$="/annuler"] button')]);

// ---------- Critère 10 : deux confirmations simultanées du même créneau ----------
const a = await connexionClient(await navigateur.newContext({ locale: 'fr-CA' }), parallele);
const b = await connexionClient(await navigateur.newContext({ locale: 'fr-CA' }), parallele);
const cible = await preparer(a, parallele, { creneau: 3 });
const memeCible = await preparer(b, parallele, { creneau: 3 });
ok(cible === memeCible, `les deux sessions visent le même créneau (${cible})`);
await Promise.all([soumettre(a, 'form[action$="/reservation"]'), soumettre(b, 'form[action$="/reservation"]')]);
const reussites = [a.url(), b.url()].filter((u) => /\/rendez-vous\/RDV-/.test(u)).length;
const prises = [await texte(a), await texte(b)].filter((t) => t.includes('vient d\'être pris')).length;
ok(reussites === 1 && prises === 1, 'critère 10 : une seule réservation réussit, l\'autre voit « Ce créneau vient d\'être pris »');
await capture(reussites && /RDV-/.test(a.url()) ? b : a, 'creneau-deja-pris');

// ---------- Visiteur ----------
const visiteur = await navigateur.newContext({ viewport: { width: 390, height: 844 }, locale: 'fr-CA' });
const pv = await visiteur.newPage();
await pv.goto(base + '/demande');
await pv.fill('#champ-first_name', 'Parcours');
await pv.fill('#champ-last_name', 'Visiteur');
await pv.fill('#champ-phone', '514 555 0199');
await pv.fill('#champ-email', `visiteur.${Date.now().toString(36)}@exemple.test`);
await pv.fill('#champ-city', 'Montréal');
await pv.fill('#champ-vehicle_make', 'Subaru');
await pv.fill('#champ-vehicle_model', 'Impreza');
await pv.fill('#champ-message', 'Demande fictive du script de vérification.');
await pv.setInputFiles('#champ-photos', { name: 'pneu.png', mimeType: 'image/png', buffer: png });
await soumettre(pv);
ok((await texte(pv)).includes('Rien n\'a été enregistré'), 'sans consentement : refus avec un message');
await pv.check('input[name=consentement]');
await pv.setInputFiles('#champ-photos', { name: 'pneu.png', mimeType: 'image/png', buffer: png });
await soumettre(pv);
const merci = await texte(pv);
const ref = merci.match(/DEM-[0-9A-Z]{6}/)?.[0];
ok(!!ref, `demande envoyée (${ref})`);
await capture(pv, 'visiteur-merci');

// ---------- Propriétaire : critère 11 ----------
const garage = await navigateur.newContext({ viewport: { width: 1280, height: 900 }, locale: 'fr-CA' });
const pg = await garage.newPage();
await pg.goto(base + '/garage/connexion');
await pg.fill('#champ-email', env.OWNER_EMAIL);
await pg.fill('#champ-password', env.OWNER_PASSWORD);
await Promise.all([pg.waitForURL(/\/garage$/), pg.click('form button[type=submit]')]);
await pg.goto(base + '/garage/demandes/' + ref);
ok((await pg.$$('main img[alt="Photo jointe à la demande"]')).length === 1, 'la photo du visiteur s\'affiche au garage');
await capture(pg, 'garage-demande');
await Promise.all([pg.waitForURL(/\/garage\/clients\/CL-/), pg.click('form[action$="/convertir"] button')]);
page = await texte(pg);
ok(page.includes('Fiche créée à partir de la demande') && page.includes('Subaru Impreza') && /BP-[0-9A-Z]{4}-[0-9A-Z]{4}/.test(page), 'critère 11 : converti en un clic — fiche, véhicule et code');
await capture(pg, 'garage-fiche-convertie');

await pg.goto(base + '/garage/clients?q=client.demo');
await pg.click('main ul a[href*="/garage/clients/CL-"]');
await pg.waitForLoadState('load');
ok((await texte(pg)).includes('Kia Soul') && (await texte(pg)).includes('Confirmé') && (await texte(pg)).includes('Annulé'), 'fiche du client démo : véhicules et rendez-vous visibles au garage');
await capture(pg, 'garage-fiche-client-demo');

await navigateur.close();
console.log(`\nCaptures : ${sortie}`);
