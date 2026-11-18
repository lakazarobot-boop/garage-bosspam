# Garage Boss PAM

Application de rendez-vous et de suivi des clients pour **Garage Boss PAM inc.**, mécanicien à domicile dans le
Grand Montréal. Le garage crée les comptes de ses clients (code d'activation), traite demandes, rendez-vous et
calendrier ; le client tient son profil et ses véhicules et prend ses rendez-vous. Réalisation : AFskills.

- **Pile** : Laravel 13, PHP 8.3, MySQL 8, Blade + Livewire 4 + Alpine.js, Tailwind CSS 4 (Vite).
- **Règles du projet** : `CLAUDE.md`. Cahier des charges et modélisation : dans la voûte d'AFskills.

## En local

```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate   # puis remplir la base et les comptes (OWNER_*, …)
php artisan migrate --seed
php artisan test                                   # base garage_bosspam_test
node tests/a11y/contrastes.mjs                     # accessibilité (axe-core), serveur sur le port 8020
```

## Démo et mises à jour

Voir **`deploy/LISEZMOI.md`** : mise en ligne sur `test.afskills.com`, base de données, flux de travail GitHub
(une branche et une demande de fusion par modification, tests automatiques, déploiement au bouton) et retour arrière.

Aucun secret dans ce dépôt : les `.env` restent sur chaque machine.
