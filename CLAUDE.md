# CLAUDE.md — Garage Boss PAM (constitution du projet)

## Quoi
Application de rendez-vous et de suivi des clients pour **Garage Boss PAM inc.**, mécanicien **à domicile** dans le
Grand Montréal. Le garage crée les comptes de ses clients (code unique d'activation), gère demandes, rendez-vous et
calendrier ; le client tient son profil et ses véhicules et prend ses rendez-vous.

## Où regarder (la voûte fait foi)
Dossier `~/Clod/Lakazalor/Lakazalor/08 🌐 PROJET WEB/🚀 Sites/🔧 Garage Boss PAM/` :
- `📐 Cahier des charges v1 (2026-11-16).md` — modules M1-M12, décisions D1-D27, critères d'acceptation, étapes ;
- `🧩 Modélisation v1 (2026-11-16).md` — tables, statuts, règles de calcul, droits, écrans, courriels ;
- `🎨 Thème clair — palette et lisibilité v1 (2026-11-16).md` — jetons de couleur aux contrastes mesurés ;
- `🔧 Garage Boss PAM — Fiche projet.md` et les fiches d'étape.

## Pile
Laravel 13, **PHP 8.3** (celle de l'hébergeur : ne rien utiliser de plus récent), **MySQL** (MAMP en local, port
8889), Blade + Livewire 4 + Alpine.js, Tailwind CSS 4 compilé par Vite **en local** (`npm run build`), police
Nunito Sans servie par le site, icônes Lucide copiées dans `resources/icons/` (`node scripts/copier-icones.mjs`).

## Règles de travail
- **Deux portes** : garde `garage` (table `users`) et garde `client` (table `clients`). Chaque action est vérifiée
  **côté serveur** (portes `Gate` par droit coché, appartenance des données au client).
- **Aucun identifiant numérique dans les adresses** : références publiques (`CL-`, `VH-`, `RDV-`, `DEM-`).
- **Couleurs** : uniquement les jetons de `resources/css/app.css` (la palette par défaut de Tailwind est désactivée).
  Pas de texte sous 14 px (`text-xs` n'existe pas), pas de texte sur une photo sans panneau opaque.
- **Français** partout (interface, courriels, messages d'erreur), fuseau `America/Toronto`, montants « 60,00 $ ».
- Tests sur MySQL (`garage_bosspam_test`) : `php artisan test`. Contrastes : `node tests/a11y/contrastes.mjs`.
- **Vérifier avant de dire « fait »** : tests verts, `npm run build`, contrôle dans le navigateur.
- Git : un commit par étape cohérente, jamais de secret versionné (`.env` reste local).
- Après chaque intervention : mettre à jour la voûte (fiche, index, Sommaire, journal, inventaire).
