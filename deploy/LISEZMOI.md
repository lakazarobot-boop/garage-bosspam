# Démo sur test.afskills.com — mise en ligne et mises à jour

Étape 7a du cahier des charges (D24) : une **démo** de l'application, avec des **données fictives seulement**,
derrière un **mot de passe commun**, jamais indexée. Hébergement : **WHC** (Web Hosting Canada), le même compte
cPanel qu'afskills.com (serveur `victoriaweb.whc.ca`, centre de données au Québec). Le sous-domaine
`test.afskills.com` existe déjà, avec son certificat HTTPS (Let's Encrypt).

> Rien ici ne contient de secret. Les mots de passe vivent dans le `.env` **du serveur** et dans
> `~/.config/lakazalor/` sur le poste (droits 600) — jamais dans Git, jamais dans la voûte.

## Comment ça marche

```
poste (ou GitHub Actions)                                    serveur WHC (PHP 8.3 seulement)
─────────────────────────                                    ────────────────────────────────
git archive de main ─► composer --no-dev ─► npm run build ─► rsync sur SSH ─► ~/garage-demo/
                                                                              ├─ .env           (jamais envoyé)
                                                                              ├─ storage/       (jamais envoyé ni effacé)
                                                                              └─ public/  ◄── racine de test.afskills.com
                                                             puis : copie de la base, artisan down, migrate, optimize, up
```

- `deploy/deployer.sh` — déploie la version **commise** de `main` (`--essai` pour voir sans rien changer,
  `--semer` au premier déploiement seulement).
- `deploy/env.demo.exemple` — modèle du `.env` du serveur.
- `deploy/exporter-base-locale.sh` — option B : reprendre la base locale (voir plus bas).
- `.github/workflows/tests.yml` — tests et style à chaque envoi et chaque demande de fusion.
- `.github/workflows/deployer-demo.yml` — déploiement depuis GitHub, **au bouton seulement**.

## 1. Dans cPanel (WHC) — à faire une fois, par le titulaire du compte

| # | Où dans cPanel | Quoi |
|---|---|---|
| 1 | **Accès SSH** → Gérer les clés SSH → Importer | coller la **clé publique** de déploiement fournie, puis **Autoriser**. Noter le nom d'utilisateur cPanel et le port SSH (souvent 22) |
| 2 | **Domaines** → `test.afskills.com` → Gérer | **racine du document** : `garage-demo/public` (le reste de l'application reste hors du Web) |
| 3 | **MultiPHP Manager** (ou « Sélectionner la version de PHP ») | **PHP 8.3** pour `test.afskills.com`. Extensions : `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `fileinfo`, `openssl`, `tokenizer`, `xml`, `ctype`, `gd`, `sodium` |
| 4 | **Bases de données MySQL** | créer la base `<compte>_garagedemo` et l'utilisateur `<compte>_garagedemo` (mot de passe fort), l'ajouter à la base avec **tous les privilèges** |
| 5 | **Tâches cron** | chaque minute : `cd /home/<compte>/garage-demo && /opt/alt/php83/usr/bin/php artisan schedule:run >> /dev/null 2>&1` (chemin de PHP à confirmer, étape 2) |
| 6 | **Délivrabilité des courriels** | vérifier que SPF et DKIM d'afskills.com sont « valides » (ils existent déjà) |

## 2. Premier déploiement (avec l'accès SSH)

1. Réglages du poste, `~/.config/lakazalor/garage-demo.env` (600) : `SSH_HOTE`, `SSH_PORT`, `SSH_UTILISATEUR`,
   `CHEMIN_APP=/home/<compte>/garage-demo`, `PHP_BIN`, `SSH_CLE` (voir l'en-tête de `deployer.sh`).
2. Repérer PHP 8.3 sur le serveur : `ls /opt/alt/php83/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php` →
   `PHP_BIN` ; vérifier `"$PHP_BIN" -v` et `"$PHP_BIN" -m` (extensions ci-dessus).
3. Créer le dossier : `mkdir -p ~/garage-demo`.
4. Y créer le `.env` à partir de `deploy/env.demo.exemple` (base, mots de passe de la démo, boîte qui reçoit les
   courriels, mot de passe commun), `chmod 600 .env`.
5. `bash deploy/deployer.sh --essai`, puis `bash deploy/deployer.sh --semer` (la clé `APP_KEY` est créée sur le
   serveur au premier passage, jamais transmise).
6. Vérifier : `https://test.afskills.com` demande le mot de passe commun ; `/version.txt` donne le commit ;
   connexion propriétaire, employé, client ; un courriel arrive dans la boîte de la démo, sujet « [Démo] … ».

## 3. La base de données : deux façons

| | Option A — **recommandée** | Option B |
|---|---|---|
| Quoi | base neuve : migrations + **données de démonstration** (propriétaire, employé, clients, rendez-vous fictifs) | copie de la base **locale** et de ses photos |
| Comment | `bash deploy/deployer.sh --semer` | `bash deploy/exporter-base-locale.sh`, importer `base.sql` dans la base vide, décompresser `photos.tar.gz` dans `storage/app`, puis `bash deploy/deployer.sh` |
| Comptes | ceux du `.env` du serveur (nouveaux mots de passe) | ceux du poste, **mêmes mots de passe** (dont les comptes d'essai) |
| Pour | démo propre, rejouable | retrouver exactement ce qu'on a testé en local |
| Contre | il faut refaire les essais faits en local | emporte les restes des parcours de test (« Parcours Vérification »…) |

Les deux ne contiennent **que des données fictives** (Loi 25).

## 4. Les modifications ensuite (GitHub)

Dépôt **privé** `lakazarobot-boop/garage-bosspam`.

1. Une branche par modification : `git switch -c correctif/xyz` (depuis `main` à jour).
2. Commits, puis `git push -u origin correctif/xyz` et une **demande de fusion** (pull request).
3. GitHub lance **Tests** (MySQL 8, toute la suite, Pint). On ne fusionne que si c'est vert.
4. Fusion dans `main`, puis déploiement : `bash deploy/deployer.sh` depuis le poste (sur `main` à jour), ou le
   bouton **Actions → Déployer la démo → Run workflow** si les secrets GitHub sont réglés.
5. Rien ne part sur la démo tout seul : chaque déploiement est un geste voulu.

## 5. Retour arrière

- **Code** : `git revert <commit>` sur `main`, puis redéployer.
- **Base** : chaque déploiement copie d'abord la base dans `storage/app/sauvegardes/avant-deploiement-*.sql`
  (les 10 dernières) ; la réimporter avec `mysql`.
- Sauvegardes de cPanel (WHC) en plus.

## 6. Ce qui reste à décider avant des données RÉELLES (étape 7b, chez le client)

Politique de confidentialité validée par le garage, évaluation des facteurs relatifs à la vie privée selon
l'hébergeur final, mandat écrit garage → AFskills, adresse postale du garage (rappels de vidange, LCAP).
