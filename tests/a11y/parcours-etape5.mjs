// Parcours de bout en bout de l'étape 5 (cahier M8, critère 12), avec captures et contrôle axe-core :
// glisser-déposer À LA SOURIS (ordinateur) et AU DOIGT (téléphone : appui long puis glisser, vrais événements
// tactiles), « appliquer », horaire hors des heures (alerte → « je confirme »), « proposer » (date en tirets),
// déplacement annulé (le rendez-vous revient), créneau vide → bloquer (formulaire prérempli) → période visible.
// Après la revue de Pat : avis « la date proposée sera retirée », sélection de plusieurs jours, et un employé au
// seul droit « Calendrier » qui déplace SANS GLISSER à 21 h 30 (la grille s'élargit pour le montrer).
// ⚠️ Le script MODIFIE la base locale : la sauvegarder avant, la restaurer après (voir la fiche de l'étape 5).
// Il part du rendez-vous de démonstration (samedi 10 h de la semaine) et suppose qu'on est avant ce vendredi.
// Il crée aussi un employé temporaire (droit « Calendrier » seul) : la restauration de la base l'efface.
// Usage : node tests/a11y/parcours-etape5.mjs <dossier-des-captures>
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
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
const sortie = process.argv[2] || join(racine, 'storage', 'app', 'captures-etape5');
mkdirSync(sortie, { recursive: true });

let etape = 0;
const capture = async (page, nom) => { etape++; await page.screenshot({ path: join(sortie, `${String(etape).padStart(2, '0')}-${nom}.png`), fullPage: true }); };
const ok = (condition, message) => { if (!condition) { console.error('❌ ' + message); process.exitCode = 1; } else console.log('✅ ' + message); };
const auditer = async (page, nom) => {
    await page.addScriptTag({ content: axe });
    const r = await page.evaluate(async () => await window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] } }));
    const deborde = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    ok(r.violations.length === 0 && !deborde, `axe ${nom} : ${r.violations.length} violation(s)${deborde ? ', débordement' : ''}`);
    for (const v of r.violations) console.log(`   · ${v.id} : ${v.help} — ${v.nodes[0]?.target.join(' ')}`);
};
const deux = (n) => String(n).padStart(2, '0');
const iso = (d) => `${d.getFullYear()}-${deux(d.getMonth() + 1)}-${deux(d.getDate())}`;
// Le samedi de la semaine courante (rendez-vous de démonstration), et les jours avant lui.
const samedi = new Date(); samedi.setDate(samedi.getDate() + ((6 - samedi.getDay() + 7) % 7));
const jourAvant = (n) => { const d = new Date(samedi); d.setDate(d.getDate() - n); return iso(d); };
const vendredi = jourAvant(1); const jeudi = jourAvant(2); const mercredi = jourAvant(3);

async function connexion(navigateur, options, compte = { email: env.OWNER_EMAIL, motDePasse: env.OWNER_PASSWORD }) {
    const contexte = await navigateur.newContext({ locale: 'fr-CA', ...options });
    const page = await contexte.newPage();
    await page.goto(base + '/garage/connexion');
    await page.fill('#champ-email', compte.email);
    await page.fill('#champ-password', compte.motDePasse);
    await Promise.all([page.waitForURL(/\/garage$/), page.click('form button[type=submit]')]);
    return page;
}
const ouvrir = async (page, vue, jour) => {
    await page.goto(`${base}/garage/calendrier?vue=${vue}&jour=${jour}`, { waitUntil: 'networkidle' });
    await page.waitForSelector('.fc-event.rdv', { timeout: 8000 });
};
// Centre de la case (jour, heure) de la vue semaine ou jour, et le haut de l'événement d'un rendez-vous.
const point = async (page, jour, heure) => {
    const colonne = await page.locator(`td.fc-timegrid-col[data-date="${jour}"]`).boundingBox();
    const ligne = await page.locator(`td.fc-timegrid-slot-lane[data-time="${heure}:00"]`).boundingBox();
    return { x: colonne.x + colonne.width / 2, y: ligne.y + 6 };
};
const poignee = async (page) => {
    const boite = await page.locator('.fc-event.rdv:not(.rdv-proposee)').first().boundingBox();
    return { x: boite.x + boite.width / 2, y: boite.y + 6 };
};
const glisserSouris = async (page, de, vers) => {
    await page.mouse.move(de.x, de.y);
    await page.mouse.down();
    await page.mouse.move(de.x, de.y + 8, { steps: 4 });
    await page.mouse.move(vers.x, vers.y, { steps: 20 });
    await page.mouse.up();
};
const debutDuRdv = async (page) => page.evaluate(() => document.querySelector('.fc-event.rdv:not(.rdv-proposee)')?.closest('td.fc-timegrid-col')?.dataset.date
    + ' ' + document.querySelector('.fc-event.rdv:not(.rdv-proposee) .rdv-texte strong')?.textContent.trim());

const navigateur = await playwright.chromium.launch();
// Fenêtre haute : toute la grille (6 h à 21 h) tient à l'écran, la souris peut viser 19 h.
const pc = await connexion(navigateur, { viewport: { width: 1280, height: 1400 } });

// 1. Ordinateur : glisser le rendez-vous du samedi 10 h au vendredi 14 h, « appliquer ».
await ouvrir(pc, 'semaine', iso(samedi));
await auditer(pc, 'calendrier, vue semaine');
await capture(pc, 'semaine-avant');
await glisserSouris(pc, await poignee(pc), await point(pc, vendredi, '14:00'));
await pc.waitForSelector('dialog[open]');
ok((await pc.textContent('dialog[open]')).includes('Déplacer le rendez-vous'), 'souris : la boîte « appliquer ou proposer » s\'ouvre au dépôt');
await auditer(pc, 'boîte de déplacement');
await capture(pc, 'boite-deplacer');
await pc.click('dialog[open] button[type=submit]');
await pc.waitForSelector('dialog[open]', { state: 'detached' }).catch(() => {});
await pc.waitForFunction(() => document.querySelector('[role=status]')?.textContent.includes('déplacé'));
await pc.waitForTimeout(500);
ok((await debutDuRdv(pc)) === `${vendredi} 14 h à 15 h`, `souris : rendez-vous au vendredi 14 h, confirmé (${await debutDuRdv(pc)})`);

// 2. Téléphone : appui long puis glisser au doigt, du vendredi 14 h à 16 h (critère 12).
const tel = await connexion(navigateur, { viewport: { width: 375, height: 812 }, hasTouch: true, isMobile: true });
await ouvrir(tel, 'jour', vendredi);
await auditer(tel, 'calendrier, vue jour au téléphone');
const cdp = await tel.context().newCDPSession(tel);
await tel.locator('.fc-event.rdv').first().scrollIntoViewIfNeeded();
const de = await poignee(tel);
const vers = await point(tel, vendredi, '16:00');
await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: de.x, y: de.y, id: 1 }] });
await tel.waitForTimeout(600);
for (let i = 1; i <= 15; i++) {
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: de.x, y: de.y + ((vers.y - de.y) * i) / 15, id: 1 }] });
    await tel.waitForTimeout(30);
}
await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
await tel.waitForSelector('dialog[open]', { timeout: 5000 }).catch(() => {});
ok(await tel.locator('dialog[open]').count() === 1, 'doigt : appui long + glisser ouvre la boîte de déplacement');
await capture(tel, 'telephone-boite-deplacer');
await tel.click('dialog[open] button[type=submit]');
await tel.waitForFunction(() => document.querySelector('[role=status]')?.textContent.includes('déplacé'));
await tel.waitForTimeout(500);
ok((await debutDuRdv(tel)) === `${vendredi} 16 h à 17 h`, `doigt : rendez-vous au vendredi 16 h (${await debutDuRdv(tel)})`);
await capture(tel, 'telephone-apres');

// 3. Ordinateur : 19 h, hors des heures → alerte, « je confirme », déplacé.
await ouvrir(pc, 'semaine', vendredi);
await glisserSouris(pc, await poignee(pc), await point(pc, vendredi, '19:00'));
await pc.waitForSelector('dialog[open]');
await pc.click('dialog[open] button[type=submit]');
await pc.waitForSelector('dialog[open] [role=alert] li');
ok((await pc.textContent('dialog[open]')).includes('En dehors des heures d\'ouverture'), 'hors des heures : alerte dans la boîte, rien d\'enregistré');
await auditer(pc, 'boîte avec alerte');
await capture(pc, 'boite-alerte');
await pc.check('dialog[open] input[type=checkbox]');
await pc.click('dialog[open] button[type=submit]');
await pc.waitForFunction(() => document.querySelector('[role=status]')?.textContent.includes('déplacé'));
await pc.waitForTimeout(500);
ok((await debutDuRdv(pc)) === `${vendredi} 19 h à 20 h`, 'confirmé : rendez-vous à 19 h');

// 4. Glisser puis « Annuler » : le rendez-vous revient à sa place.
await glisserSouris(pc, await poignee(pc), await point(pc, mercredi, '09:00'));
await pc.waitForSelector('dialog[open]');
await pc.click('dialog[open] button:has-text("Annuler")');
await pc.waitForTimeout(300);
ok((await debutDuRdv(pc)) === `${vendredi} 19 h à 20 h`, 'annulé : le rendez-vous revient à 19 h, rien d\'enregistré');

// 5. « Proposer » : jeudi 9 h ; le rendez-vous reste, la date proposée paraît en tirets.
await glisserSouris(pc, await poignee(pc), await point(pc, jeudi, '09:00'));
await pc.waitForSelector('dialog[open]');
await pc.check('dialog[open] input[value=proposer]');
await pc.fill('#champ-message-deplacer', 'Jeudi matin, ça vous irait ?');
await pc.click('dialog[open] button[type=submit]');
await pc.waitForFunction(() => document.querySelector('[role=status]')?.textContent.includes('proposée'));
await pc.waitForTimeout(600);
ok(await pc.locator('.fc-event.rdv-proposee').count() === 1 && (await debutDuRdv(pc)) === `${vendredi} 19 h à 20 h`, 'proposé : date en tirets le jeudi, rendez-vous gardé à 19 h');
await auditer(pc, 'calendrier avec proposition');
await capture(pc, 'semaine-proposition');

// 5 bis. Glisser un rendez-vous qui a une autre date proposée : la boîte dit que la proposition sera retirée.
await glisserSouris(pc, await poignee(pc), await point(pc, mercredi, '10:00'));
await pc.waitForSelector('dialog[open]');
ok((await pc.textContent('dialog[open]')).includes('L\'autre date proposée au client sera retirée.'), 'proposition en attente : « sera retirée » annoncé avant d\'appliquer');
await pc.click('dialog[open] button:has-text("Annuler")');
await pc.waitForTimeout(300);

// 6. Créneau vide → « Bloquer » : formulaire prérempli, période visible ensuite.
const libre = await point(pc, mercredi, '15:00');
await pc.mouse.click(libre.x, libre.y);
await pc.waitForSelector('dialog[open]');
ok((await pc.textContent('dialog[open]')).includes('Bloquer de 15 h à 15 h 30'), 'créneau vide : « prendre un rendez-vous » ou « bloquer de 15 h à 15 h 30 »');
await auditer(pc, 'boîte du créneau vide');
await capture(pc, 'boite-creneau');
await Promise.all([pc.waitForLoadState('load'), pc.click('dialog[open] a:has-text("Bloquer")')]);
ok(await pc.inputValue('#champ-date') === mercredi && await pc.inputValue('#champ-heure_debut') === '15:00' && await pc.inputValue('#champ-heure_fin') === '15:30', 'fermetures : jour et heures préremplis');
await pc.fill('#champ-reason', 'Pièces à chercher');
await Promise.all([pc.waitForLoadState('load'), pc.click('form[action$="/fermetures"] button[type=submit]')]);
await ouvrir(pc, 'semaine', mercredi);
ok((await pc.textContent('.fc')).includes('Pièces à chercher'), 'période bloquée visible dans le calendrier');

// 6 bis. Vue mois : glisser sur trois jours → « Bloquer ces journées », du premier au dernier.
await pc.goto(`${base}/garage/calendrier?vue=mois&jour=${mercredi}`, { waitUntil: 'networkidle' });
await pc.waitForSelector('.fc-daygrid-day');
const caseDu = await pc.locator(`td.fc-daygrid-day[data-date="${mercredi}"]`).boundingBox();
const caseAu = await pc.locator(`td.fc-daygrid-day[data-date="${vendredi}"]`).boundingBox();
await glisserSouris(pc, { x: caseDu.x + caseDu.width / 2, y: caseDu.y + caseDu.height - 8 }, { x: caseAu.x + caseAu.width / 2, y: caseAu.y + caseAu.height - 8 });
await pc.waitForSelector('dialog[open]');
const lien = await pc.getAttribute('dialog[open] a:has-text("Bloquer")', 'href');
ok((await pc.textContent('dialog[open]')).includes('Bloquer ces journées') && lien.includes(`date=${mercredi}`) && lien.includes(`au=${vendredi}`), 'plusieurs jours : « Bloquer ces journées », du premier au dernier');
await pc.keyboard.press('Escape');

// 6 ter. Employé au seul droit « Calendrier » : un rendez-vous confirmé se déplace, pas une date en attente du
// client ; pas de fiche ; « Déplacer… » sans glisser, à 21 h 30 (alerte, « je confirme ») ; la grille s'élargit.
await ouvrir(pc, 'semaine', vendredi);
await pc.goto(await pc.getAttribute('a.fc-event.rdv:not(.rdv-proposee)', 'href'));
await Promise.all([pc.waitForLoadState('load'), pc.click('form[action$="/retirer-proposition"] button')]);
ok((await pc.textContent('main')).includes('Autre date retirée'), 'propriétaire : proposition retirée, rendez-vous confirmé à sa date');
const motDePasse = randomBytes(12).toString('hex');
execFileSync('php', ['artisan', 'tinker', '--execute', `App\\Models\\User::factory()->avecDroits([App\\Enums\\Permission::Calendrier])->create(['email' => 'calendrier.parcours@exemple.test', 'password' => '${motDePasse}']);`], { cwd: racine });
const cal = await connexion(navigateur, { viewport: { width: 1280, height: 1400 } }, { email: 'calendrier.parcours@exemple.test', motDePasse });
await ouvrir(cal, 'semaine', vendredi);
const rdvCal = cal.locator('.fc-event.rdv:not(.rdv-proposee)').first();
ok(await rdvCal.evaluate((e) => e.classList.contains('fc-event-draggable') && !e.getAttribute('href')), 'employé « Calendrier » : rendez-vous confirmé déplaçable, sans lien vers la fiche');
await rdvCal.click();
await cal.waitForSelector('dialog[open] #champ-details-heure');
await auditer(cal, 'détails avec « Déplacer… »');
await capture(cal, 'calendrier-seul-details');
await cal.fill('dialog[open] #champ-details-heure', '21:30');
await cal.click('dialog[open] button:has-text("Déplacer")');
await cal.waitForSelector('dialog[open] #titre-deplacer');
ok(await cal.locator('dialog[open] input[value=proposer]').count() === 0, 'employé « Calendrier » : « Proposer » n\'est pas offert');
await cal.click('dialog[open] button[type=submit]');
await cal.waitForSelector('dialog[open] [role=alert] li');
await cal.check('dialog[open] input[type=checkbox]');
await cal.click('dialog[open] button[type=submit]');
await cal.waitForFunction(() => document.querySelector('[role=status]')?.textContent.includes('déplacé'));
await cal.waitForTimeout(600);
ok((await debutDuRdv(cal)) === `${vendredi} 21 h 30 à 22 h 30`, 'sans glisser : déplacé à 21 h 30, et visible (grille élargie)');
await auditer(cal, 'grille élargie');
await capture(cal, 'calendrier-seul-21h30');

// 7. Les vues mois et liste, au téléphone.
for (const vue of ['mois', 'liste']) {
    await tel.goto(`${base}/garage/calendrier?vue=${vue}&jour=${vendredi}`, { waitUntil: 'networkidle' });
    await tel.waitForSelector('.fc-view');
    await auditer(tel, `vue ${vue} au téléphone`);
    await capture(tel, `telephone-${vue}`);
}

await navigateur.close();
