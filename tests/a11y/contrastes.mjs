// Contrôle d'accessibilité (axe-core, WCAG 2.1 A et AA, contrastes compris) sur les pages du site,
// en ordinateur (1280 px) et en téléphone (375 px). Charte du thème clair § 9.
// Prérequis : le site tourne (php artisan serve --port=8020) et Playwright est installé (global).
// Usage : node tests/a11y/contrastes.mjs [adresse]   (défaut : http://127.0.0.1:8020)
// Les comptes viennent du .env (OWNER_EMAIL / OWNER_PASSWORD, EMPLOYE_DEMO_PASSWORD) : rien n'est écrit ici.
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const require = createRequire(import.meta.url);
let playwright;
try { playwright = require('playwright'); } catch { playwright = require('/opt/homebrew/lib/node_modules/playwright'); }
const axe = readFileSync(join(racine, 'node_modules', 'axe-core', 'axe.min.js'), 'utf8');

const env = Object.fromEntries(readFileSync(join(racine, '.env'), 'utf8').split('\n')
    .filter((l) => /^[A-Z_]+=/.test(l)).map((l) => { const i = l.indexOf('='); return [l.slice(0, i), l.slice(i + 1).replace(/^"|"$/g, '')]; }));
const base = process.argv[2] || 'http://127.0.0.1:8020';

const parcours = [
    { compte: null, pages: ['/', '/demande', '/activer', '/connexion', '/mot-de-passe-oublie', '/confidentialite', '/garage/connexion', '/garage/mot-de-passe-oublie', '/page-qui-n-existe-pas'] },
    { compte: { porte: 'garage', email: env.OWNER_EMAIL, motDePasse: env.OWNER_PASSWORD },
      pages: ['/garage', '/garage/clients', '/garage/clients/nouveau', 'FICHE_INVITE', 'FICHE_ACTIF', 'FICHE_IMPRIMABLE', '/garage/employes', '/garage/employes/nouveau', 'EMPLOYE_MODIFIER', '/garage/journal',
             '/garage/services', '/garage/services/nouveau', '/garage/services/changement-d-huile/modifier',
             '/garage/parametres', '/garage/parametres/garage', '/garage/parametres/heures', '/garage/fermetures',
             '/garage/parametres/rendez-vous', '/garage/parametres/frais-et-taxes', '/garage/calendrier'] },
    { compte: { porte: 'garage', email: 'employe@garagebosspam.test', motDePasse: env.EMPLOYE_DEMO_PASSWORD }, pages: ['/garage', '/garage/clients', '/garage/fermetures', '/garage/calendrier'] },
    { compte: { porte: 'client', email: 'client.demo@garagebosspam.test', motDePasse: env.CLIENT_DEMO_PASSWORD }, pages: ['/mon-espace'] },
    { compte: null, pages: ['ACTIVATION_ETAPE_2'] },
];
const ecrans = [{ nom: 'ordinateur', width: 1280, height: 900 }, { nom: 'téléphone', width: 375, height: 812 }];


// Pages dont l'adresse dépend des données : on la lit dans la page qui y mène.
let codeDemo = null;
async function lienDe(page, liste, selecteur) {
    await page.goto(base + liste, { waitUntil: 'networkidle' });
    return page.evaluate((s) => document.querySelector(s)?.getAttribute('href')?.replace(location.origin, '') ?? null, selecteur);
}
async function resoudre(page, etiquette) {
    switch (etiquette) {
        case 'FICHE_INVITE': return lienDe(page, '/garage/clients?statut=invite', 'main ul a[href*="/garage/clients/CL-"]');
        case 'FICHE_ACTIF': return lienDe(page, '/garage/clients?statut=actif', 'main ul a[href*="/garage/clients/CL-"]');
        case 'FICHE_IMPRIMABLE': {
            const fiche = await lienDe(page, '/garage/clients?statut=invite', 'main ul a[href*="/garage/clients/CL-"]');
            if (!fiche) return null;
            await page.goto(base + fiche, { waitUntil: 'networkidle' });
            codeDemo = await page.evaluate(() => document.querySelector('p.font-mono')?.textContent.trim() ?? null);
            return fiche + '/fiche-acces';
        }
        case 'EMPLOYE_MODIFIER': return lienDe(page, '/garage/employes', 'a[href*="/garage/employes/EMP-"]');
        case 'ACTIVATION_ETAPE_2': return codeDemo ? 'ACTIVATION' : null;
        default: return etiquette;
    }
}

const navigateur = await playwright.chromium.launch();
let total = 0;
for (const ecran of ecrans) {
    for (const { compte, pages } of parcours) {
        const contexte = await navigateur.newContext({ viewport: { width: ecran.width, height: ecran.height }, locale: 'fr-CA' });
        const page = await contexte.newPage();
        if (compte) {
            const garage = compte.porte === 'garage';
            await page.goto(base + (garage ? '/garage/connexion' : '/connexion'));
            await page.fill('#champ-email', compte.email);
            await page.fill('#champ-password', compte.motDePasse);
            await Promise.all([page.waitForURL(garage ? /\/garage$/ : /\/mon-espace$/), page.click('form button[type=submit]')]);
        }
        for (const etiquette of pages) {
            const chemin = await resoudre(page, etiquette);
            if (!chemin) { console.log(`⚠️  [${ecran.nom}] ${etiquette} : page introuvable, contrôle sauté`); continue; }
            if (chemin === 'ACTIVATION') {
                // Étape 2 de l'activation, atteinte avec le code d'un client fictif lu sur sa fiche (le code n'est pas consommé).
                await page.goto(base + '/activer');
                await page.fill('#champ-code', codeDemo);
                await Promise.all([page.waitForURL(/\/activer\/compte$/), page.click('form button[type=submit]')]);
            }
            const reponse = chemin === 'ACTIVATION' ? { status: () => 200 } : await page.goto(base + chemin, { waitUntil: 'networkidle' });
            await page.addScriptTag({ content: axe });
            const resultat = await page.evaluate(async () => await window.axe.run(document, {
                runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] },
            }));
            const debordement = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
            const qui = compte ? compte.email.split('@')[0] : 'visiteur';
            const affiche = chemin === 'ACTIVATION' ? '/activer/compte' : chemin;
            const violations = resultat.violations;
            total += violations.length + (debordement ? 1 : 0);
            const etat = violations.length || debordement ? '❌' : '✅';
            console.log(`${etat} [${ecran.nom}] ${qui} ${affiche} (HTTP ${reponse.status()}) — ${violations.length} violation(s)${debordement ? ', DÉBORDEMENT HORIZONTAL' : ''}, ${resultat.passes.length} règles respectées`);
            for (const v of violations) {
                console.log(`   · ${v.id} (${v.impact}) : ${v.help}`);
                for (const n of v.nodes.slice(0, 3)) console.log(`       ${n.target.join(' ')} — ${n.failureSummary.split('\n').slice(1, 2).join(' ').trim()}`);
            }
        }
        await contexte.close();
    }
}
await navigateur.close();
console.log(total ? `\n${total} problème(s) à corriger.` : '\nAucune violation : contrastes et accessibilité conformes sur toutes les pages contrôlées.');
process.exit(total ? 1 : 0);
