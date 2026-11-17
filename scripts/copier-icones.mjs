// Copie dans resources/icons/ les icônes Lucide utilisées par l'application (licence ISC).
// Les SVG sont versionnés : node_modules n'est jamais envoyé chez l'hébergeur.
// Usage : node scripts/copier-icones.mjs
import { copyFileSync, existsSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = join(dirname(fileURLToPath(import.meta.url)), '..');
const source = join(racine, 'node_modules', 'lucide-static', 'icons');
const cible = join(racine, 'resources', 'icons');

const icones = [
    // Accueil
    'wrench', 'clock', 'shield-check', 'car', 'calendar', 'bell', 'clipboard-list', 'gauge',
    'chevron-right', 'phone', 'map-pin', 'mail', 'log-in', 'key-round', 'house', 'snowflake',
    // Tableau de bord du garage
    'layout-dashboard', 'inbox', 'calendar-days', 'calendar-check', 'users', 'settings', 'user-cog',
    'scroll-text', 'log-out', 'menu', 'x', 'construction', 'circle-alert', 'circle-check', 'lock',
    'route', 'badge-check', 'eye', 'eye-off',
    // Étape 1 : clients, codes, employés, journal
    'user-plus', 'user-x', 'user-check', 'user-round', 'pencil', 'send', 'copy', 'printer', 'refresh-cw',
    'arrow-left', 'search', 'check',
    // Étape 2 : services, heures, fermetures, frais et taxes
    'calendar-x', 'circle-pause', 'circle-play', 'arrow-up', 'arrow-down', 'plus', 'trash-2', 'percent',
    'receipt', 'building-2', 'timer', 'hourglass', 'calculator', 'calendar-range', 'info',
    // Étape 3 : espace client, réservation, demandes
    'camera', 'navigation', 'message-square', 'archive', 'ban', 'chevron-left',
    // Étape 6 : arrêt des rappels de vidange
    'bell-off',
];

mkdirSync(cible, { recursive: true });
let manquantes = 0;
for (const nom of icones) {
    const fichier = join(source, `${nom}.svg`);
    if (!existsSync(fichier)) {
        console.error(`Icône introuvable : ${nom}`);
        manquantes++;
        continue;
    }
    copyFileSync(fichier, join(cible, `${nom}.svg`));
}
console.log(`${icones.length - manquantes} icônes copiées dans resources/icons/`);
process.exit(manquantes ? 1 : 0);
