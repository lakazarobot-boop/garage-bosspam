// Critère 14 (cahier § 9) : score d'accessibilité Lighthouse ≥ 95 sur les pages du site (visiteur, garage, client),
// au téléphone (réglage par défaut de Lighthouse). Lighthouse n'est PAS une dépendance du projet : l'installer à part,
// puis donner son dossier :
//   npm install --prefix /tmp/lh --save-exact lighthouse@13.6.0
//   LIGHTHOUSE_DIR=/tmp/lh node tests/a11y/lighthouse.mjs
// Prérequis : prévisualisation « garage-bosspam » (8020) ; comptes lus dans le .env. Lecture seule : rien n'est écrit.
import { createRequire } from 'node:module';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const racine = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const require = createRequire(import.meta.url);
let playwright;
try { playwright = require('playwright'); } catch { playwright = require('/opt/homebrew/lib/node_modules/playwright'); }
const dossier = process.env.LIGHTHOUSE_DIR;
if (!dossier) { console.error('LIGHTHOUSE_DIR manquant (voir l\'en-tête).'); process.exit(2); }
const { default: lighthouse } = await import(pathToFileURL(join(dossier, 'node_modules', 'lighthouse', 'core', 'index.js')).href);

const env = Object.fromEntries(readFileSync(join(racine, '.env'), 'utf8').split('\n')
    .filter((l) => /^[A-Z_]+=/.test(l)).map((l) => { const i = l.indexOf('='); return [l.slice(0, i), l.slice(i + 1).replace(/^"|"$/g, '')]; }));
const base = 'http://127.0.0.1:8020';
const SEUIL = 95;

const parcours = [
    { compte: null, pages: ['/', '/demande', '/confidentialite', '/connexion', '/garage/connexion'] },
    { compte: { porte: 'garage', email: env.OWNER_EMAIL, motDePasse: env.OWNER_PASSWORD },
      pages: ['/garage', '/garage/a-traiter', '/garage/calendrier', '/garage/rendez-vous', '/garage/clients', '/garage/avis', '/garage/conservation'] },
    { compte: { porte: 'client', email: 'client.demo@garagebosspam.test', motDePasse: env.CLIENT_DEMO_PASSWORD },
      pages: ['/mon-espace', '/mon-espace/rendez-vous', '/mon-espace/vehicules', '/mon-espace/profil', '/mon-espace/avis'] },
];

// Chaque compte a SON navigateur (profil persistant, port de débogage) : on s'y connecte avec Playwright, puis
// Lighthouse note les pages dans ce même navigateur, avec sa vraie session (un témoin passé en en-tête se perdait).
let echecs = 0;
let plusBas = 100;
let port = 9330;
for (const { compte, pages } of parcours) {
    port++;
    const profil = mkdtempSync(join(tmpdir(), 'lh-garage-'));
    const contexte = await playwright.chromium.launchPersistentContext(profil, { headless: true, args: [`--remote-debugging-port=${port}`] });
    try {
        if (compte) {
            const page = contexte.pages()[0] ?? await contexte.newPage();
            const garage = compte.porte === 'garage';
            await page.goto(base + (garage ? '/garage/connexion' : '/connexion'));
            await page.fill('#champ-email', compte.email);
            await page.fill('#champ-password', compte.motDePasse);
            await Promise.all([page.waitForURL(garage ? /\/garage$/ : /\/mon-espace$/), page.click('form button[type=submit]')]);
        }
        for (const chemin of pages) {
            const resultat = await lighthouse(base + chemin, {
                port, output: 'json', logLevel: 'error', onlyCategories: ['accessibility'],
                // Sans ceci, Lighthouse vide le stockage du site avant chaque page : la session saute, et la page notée
                // serait… celle de connexion (d'où la vérification de l'adresse finale plus bas).
                disableStorageReset: true,
            });
            const score = Math.round((resultat.lhr.categories.accessibility.score ?? 0) * 100);
            plusBas = Math.min(plusBas, score);
            const qui = compte ? compte.email.split('@')[0] : 'visiteur';
            const rates = Object.values(resultat.lhr.audits).filter((a) => a.score === 0 && a.scoreDisplayMode === 'binary').map((a) => a.id);
            const surLaPage = resultat.lhr.finalDisplayedUrl.startsWith(base + chemin.split('?')[0]);
            const bon = score >= SEUIL && surLaPage;
            if (!bon) echecs++;
            console.log(`${bon ? '✅' : '❌'} ${qui} ${chemin} : ${score}${rates.length ? ` — à revoir : ${rates.join(', ')}` : ''}${surLaPage ? '' : ` (redirigé vers ${resultat.lhr.finalDisplayedUrl})`}`);
        }
    } finally {
        await contexte.close();
        rmSync(profil, { recursive: true, force: true });
    }
}
console.log(echecs ? `\n${echecs} page(s) sous ${SEUIL}.` : `\nToutes les pages à ${SEUIL} ou plus (la plus basse : ${plusBas}).`);
process.exit(echecs ? 1 : 0);
