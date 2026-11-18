# Mise en ligne, mises à jour et transfert

Le site d'essai est **test.afskills.com**, chez **WHC** (Web Hosting Canada), sur le compte cPanel d'afskills.com
(serveur `victoriaweb.whc.ca`, centre de données au Québec). Il est configuré **exactement comme le site final**
(`APP_ENV=production`, aucun mode ni donnée « démo ») : le jour du go du client, on le transfère sur son domaine en
ne changeant que ce qui dépend du domaine (§ 6). Depuis le 18/11, il est **ouvert à tous** dès qu'on a le lien, mais
**jamais référencé** par Google (`SITE_INDEXABLE=false` : « noindex » sur chaque page).

> Rien ici ne contient de secret. Les mots de passe vivent dans le `.env` **du serveur** et dans
> `~/.config/lakazalor/` sur le poste (droits 600) — jamais dans Git, jamais dans la voûte.

## Comment ça marche

```
poste (ou GitHub Actions)                                    serveur (PHP 8.3 seulement)
─────────────────────────                                    ───────────────────────────
git archive de main ─► composer --no-dev ─► npm run build ─► rsync sur SSH ─► ~/test.afskills.com/
                                                                              ├─ .htaccess     (tout passe par public/)
                                                                              ├─ .env          (jamais envoyé)
                                                                              ├─ storage/      (jamais envoyé ni effacé)
                                                                              └─ public/
                                                             puis : copie de la base, maintenance, migrate, optimize
```

- `deploy/deployer.sh` — déploie la version **commise** de `main` (`--essai` pour voir sans rien changer,
  `--premier` au tout premier déploiement).
- `deploy/env.serveur.exemple` — modèle du `.env` du serveur ; les lignes « ← au transfert » sont les seules à changer.
- `.htaccess` (racine du projet) — quand la racine du site pointe sur le dossier de l'application (comme le dossier
  `test.afskills.com` de cPanel, ou `public_html` ailleurs), tout est servi depuis `public/` : le code, le `.env` et
  `storage/` ne sont jamais accessibles. Sans effet si la racine pointe déjà sur `public/`.
  Les adresses en « / » final (`/connexion/`) redirigent vers la même sans « / », jamais vers `/public/…` : règles
  lues dans la requête d'origine (`THE_REQUEST`), `DirectorySlash Off` (test `ReglesHtaccessTest`, 2026-11-18).
- `.github/workflows/tests.yml` — tests et style à chaque envoi et chaque demande de fusion.
- `.github/workflows/deployer.yml` — déploiement depuis GitHub, **au bouton seulement**.

## 1. Dans cPanel (WHC) — une fois

Le dossier `test.afskills.com` existe déjà (racine du sous-domaine, certificat HTTPS en place). Constaté le 18/11 :
SSH de WHC sur le **port 27** ; la clé s'autorise pour le **compte cPanel principal** (« Utilisateur actuel » dans
cPanel), pas pour un sous-compte du Gestionnaire d'utilisateurs ; base **MariaDB 10.11** ; PHP 8.3 de cPanel
(`ea-php83`) a toutes les extensions, `alt-php83` non. Il faut :

| # | Où dans cPanel | Quoi |
|---|---|---|
| 1 | **Accès SSH** → Gérer les clés SSH → Importer | coller la **clé publique** de déploiement fournie, puis **Autoriser**. Donner le nom d'utilisateur cPanel et le port SSH |
| 2 | **Bases de données MySQL** | créer la base `<compte>_garagebosspam` et l'utilisateur du même nom (mot de passe fort), avec **tous les privilèges** |
| 3 | **MultiPHP Manager** (ou « Sélectionner la version de PHP ») | **PHP 8.3** pour `test.afskills.com` ; extensions : `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `fileinfo`, `openssl`, `tokenizer`, `xml`, `ctype`, `gd`, `sodium` |
| 4 | **Tâches cron** | chaque minute : `cd /home/<compte>/test.afskills.com && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1` |

Avec l'accès SSH, les points 2 à 4 peuvent aussi se faire en ligne de commande (`uapi`, `crontab`) ; on les vérifie
de toute façon à la première connexion.

## 2. Premier déploiement

1. Réglages du poste, `~/.config/lakazalor/garage-bosspam-serveur.env` (600) : voir l'en-tête de `deployer.sh`.
2. Première connexion : repérer PHP 8.3 (`ls /opt/alt/php83/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php`),
   vérifier les extensions (`-m`), **regarder le dossier** `test.afskills.com` (`ls -la`, `.htaccess` existant :
   le bloc PHP de cPanel est repris automatiquement par le script).
3. Créer `~/test.afskills.com/.env` depuis `deploy/env.serveur.exemple`, `chmod 600`.
4. `bash deploy/deployer.sh --essai` (lire la liste), puis `bash deploy/deployer.sh --premier` : migrations (toutes
   les tables, les 5 services de départ), compte du **propriétaire** depuis le `.env`, clé `APP_KEY` créée sur le
   serveur (jamais transmise).
5. Vérifier : en-tête `X-Robots-Tag: noindex` sur les pages (et l'identifiant commun demandé si l'accès privé est réglé) ; `/version.txt` donne le commit ; **rien hors de
   `public/` n'est servi** (`/.env`, `/composer.json`, `/storage/logs/`, `/vendor/autoload.php` → 404) ;
   `/connexion/` → `/connexion` (jamais `/public/`) ; connexion du propriétaire ; un courriel part et arrive (invitation d'un employé, code d'un client).
6. Ensuite, les comptes d'essai (employé, clients) se créent **par l'application**, comme le fera le garage :
   invitation d'un employé, fiche client et code d'activation.

## 3. Les modifications (GitHub)

Dépôt **privé** `lakazarobot-boop/garage-bosspam`.

1. Une branche par modification : `git switch -c correctif/xyz` (depuis `main` à jour).
2. Commits, puis `git push -u origin correctif/xyz` et une **demande de fusion** (pull request).
3. GitHub lance **Tests** (MySQL 8, toute la suite, Pint). On ne fusionne que si c'est vert.
4. Fusion dans `main`, puis déploiement : `bash deploy/deployer.sh` depuis le poste (sur `main` à jour), ou le
   bouton **Actions → Déployer → Run workflow** (branche `main`) : cocher « Essai » pour voir d'abord ce qui serait
   envoyé sans rien changer, puis relancer sans la case pour déployer.
5. Rien ne part sur le serveur tout seul : chaque déploiement est un geste voulu.

**Le bouton de GitHub (réglé le 2026-11-18).** Environnement `serveur` (Settings → Environments), limité à `main`,
avec 8 secrets : `SSH_HOTE`, `SSH_PORT`, `SSH_UTILISATEUR`, `CHEMIN_APP`, `PHP_BIN`, `URL_SITE`, `SSH_KNOWN_HOSTS`
(empreintes du serveur, vérifiées contre celles du poste) et `SSH_CLE` : une clé **propre à GitHub** (commentaire
« github-actions garage-bosspam deploiement »), autorisée dans `~/.ssh/authorized_keys` du compte du serveur, qui
n'existe nulle part ailleurs (effacée du poste après l'envoi). La retirer : supprimer sa ligne dans
`authorized_keys` (ou cPanel → Accès SSH) ; la remplacer : nouvelle clé, nouvelle ligne, nouveau secret `SSH_CLE`.

## 4. Retour arrière

- **Code** : `git revert <commit>` sur `main`, puis redéployer.
- **Base** : chaque déploiement copie d'abord la base dans `storage/app/sauvegardes/avant-deploiement-*.sql`
  (les 10 dernières) ; la réimporter avec `mysql`.
- Sauvegardes de cPanel (WHC) en plus.

## 5. Données

- Sur test.afskills.com : **aucune donnée réelle de client** tant que le mandat écrit garage → AFskills n'est pas
  signé et la politique de confidentialité validée (Loi 25). Comptes et rendez-vous d'essai seulement. Le site étant
  ouvert, le formulaire de demande public marche pour quiconque a le lien : ne pas diffuser le lien hors des essais.
- Les comptes d'essai créés ici partent avec la base si on la reprend au transfert (§ 6, point 4) ; sinon base neuve.
- Aucune donnée d'exemple n'est semée en production : le propriétaire seulement (les données fictives « Démo » du
  poste restent sur le poste).

## 6. Le jour du go du client : transfert sur son domaine

1. Sur le nouvel hébergement : PHP 8.3, une base MySQL, l'accès SSH (clé de déploiement), le cron (§ 1).
2. Nouveau fichier de réglages du poste (hôte, utilisateur, `CHEMIN_APP`, `URL_SITE`) et nouveaux secrets de
   l'environnement GitHub `serveur` (dont une clé SSH autorisée chez le nouvel hébergeur et ses empreintes).
3. `.env` du nouveau serveur = celui de test.afskills.com, en changeant **seulement** les lignes « ← au transfert » :
   `APP_URL`, la base (`DB_*`), l'envoi des courriels (`MAIL_MAILER`, `MAIL_FROM_ADDRESS` du domaine du client),
   et **`SITE_INDEXABLE=true`** pour que Google référence le site (vider aussi `ACCES_PRIVE_MOT_DE_PASSE` s'il a été réglé). Garder `APP_KEY` si on reprend la base (sinon les
   codes d'activation chiffrés ne se liraient plus).
4. `bash deploy/deployer.sh --premier` (base neuve) — ou, pour reprendre la base d'essai : `mysqldump` sur
   test.afskills.com, import dans la nouvelle base, copie de `storage/app/private` (photos), puis
   `bash deploy/deployer.sh`.
5. Avant d'ouvrir aux vrais clients : politique de confidentialité validée par le garage, évaluation liée à
   l'hébergement final, mandat écrit, adresse postale du garage (rappels de vidange, LCAP).
