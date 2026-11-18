#!/usr/bin/env bash
# Déploie la version COMMISE de la branche main sur la démo (test.afskills.com, hébergement WHC).
#
# Le serveur n'a besoin que de PHP 8.3 : la version est préparée ici (dépendances PHP sans les outils de
# développement, CSS et JavaScript compilés), puis envoyée par rsync sur SSH. Le .env du serveur, storage/
# (photos, journaux, sessions) et bootstrap/cache ne sont jamais envoyés ni effacés.
#
# Réglages, HORS Git (aucun secret ici) : ~/.config/lakazalor/garage-demo.env, droits 600 :
#   SSH_HOTE=victoriaweb.whc.ca   SSH_PORT=22   SSH_UTILISATEUR=<compte cPanel>
#   CHEMIN_APP=/home/<compte cPanel>/garage-demo   PHP_BIN=/opt/alt/php83/usr/bin/php
#   SSH_CLE=~/.ssh/garage_demo_whc   (clé autorisée dans cPanel → Accès SSH)
#
# Usage :
#   bash deploy/deployer.sh --essai      montre ce qui serait envoyé, ne change rien
#   bash deploy/deployer.sh              déploie (mise à jour : migrations + caches)
#   bash deploy/deployer.sh --semer      PREMIER déploiement seulement : crée aussi les comptes et données de démo
set -euo pipefail
cd "$(dirname "$0")/.."

REGLAGES="${REGLAGES:-$HOME/.config/lakazalor/garage-demo.env}"
[ -f "$REGLAGES" ] || { echo "Réglages introuvables : $REGLAGES (voir l'en-tête du script)."; exit 1; }
# shellcheck disable=SC1090
source "$REGLAGES"
: "${SSH_HOTE:?}" "${SSH_PORT:?}" "${SSH_UTILISATEUR:?}" "${CHEMIN_APP:?}" "${PHP_BIN:?}" "${SSH_CLE:?}"

ESSAI=0; SEMER=0
for arg in "$@"; do
    case "$arg" in
        --essai) ESSAI=1 ;;
        --semer) SEMER=1 ;;
        *) echo "Option inconnue : $arg"; exit 1 ;;
    esac
done

# 1. Seulement ce qui est commis sur main : jamais un fichier en cours d'écriture.
[ "$(git rev-parse --abbrev-ref HEAD)" = "main" ] || { echo "Pas sur la branche main : arrêt."; exit 1; }
[ -z "$(git status --porcelain)" ] || { echo "Des changements ne sont pas commis : arrêt."; exit 1; }
VERSION="$(git rev-parse --short HEAD)"

SSH_CMD="ssh -p $SSH_PORT -i ${SSH_CLE/#\~/$HOME} -o IdentitiesOnly=yes"
DISTANT="$SSH_UTILISATEUR@$SSH_HOTE"

# 2. Le serveur doit avoir son .env (créé à la main depuis deploy/env.demo.exemple).
$SSH_CMD "$DISTANT" "test -f '$CHEMIN_APP/.env'" || { echo "Pas de .env sur le serveur ($CHEMIN_APP/.env) : voir deploy/LISEZMOI.md, étape 4."; exit 1; }

# 3. Préparer la version dans un dossier temporaire (le dépôt local n'est pas touché).
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
git archive HEAD | tar -x -C "$TMP"
(
    cd "$TMP"
    composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
    npm ci --silent --no-audit --no-fund
    npm run build --silent
    rm -rf node_modules
    echo "$VERSION" > public/version.txt
)

# 4. Envoyer (rsync --delete : le serveur reçoit exactement la version, sauf les exclusions).
RSYNC_OPTS=(-az --delete --exclude-from=deploy/rsync-exclusions.txt -e "$SSH_CMD")
if [ "$ESSAI" = 1 ]; then
    rsync "${RSYNC_OPTS[@]}" --dry-run --itemize-changes "$TMP/" "$DISTANT:$CHEMIN_APP/" | head -200
    echo "Essai seulement : rien n'a été envoyé (version $VERSION)."
    exit 0
fi
rsync "${RSYNC_OPTS[@]}" "$TMP/" "$DISTANT:$CHEMIN_APP/"

# 5. Sur le serveur : maintenance le temps des migrations, caches, puis remise en ligne (même en cas d'échec).
$SSH_CMD "$DISTANT" bash -s -- "$CHEMIN_APP" "$PHP_BIN" "$SEMER" <<'SUR_LE_SERVEUR'
set -euo pipefail
cd "$1"; PHP="$2"; SEMER="$3"
mkdir -p storage/app/private storage/app/sauvegardes storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chmod -R u+rwX,go-w storage bootstrap/cache
# Premier passage : la clé de chiffrement de l'application est créée sur le serveur, jamais transmise.
grep -q '^APP_KEY=base64:' .env || "$PHP" artisan key:generate --force
# Copie de la base AVANT les migrations (les 10 dernières sont gardées) : un retour arrière reste possible.
val() { grep -E "^$1=" .env | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
if [ "$SEMER" != 1 ]; then
    MYSQL_PWD="$(val DB_PASSWORD)" mysqldump -h "$(val DB_HOST)" -u "$(val DB_USERNAME)" --single-transaction --no-tablespaces "$(val DB_DATABASE)" \
        > "storage/app/sauvegardes/avant-deploiement-$(date +%Y%m%d-%H%M%S).sql"
    ls -1t storage/app/sauvegardes/avant-deploiement-*.sql | tail -n +11 | xargs -r rm -f
fi
"$PHP" artisan down --retry=30 || true
trap '"$PHP" artisan up' EXIT
if [ "$SEMER" = 1 ]; then
    "$PHP" artisan migrate --force --seed
else
    "$PHP" artisan migrate --force
fi
"$PHP" artisan optimize
SUR_LE_SERVEUR

echo "Déployé : version $VERSION sur https://test.afskills.com (vérifier : https://test.afskills.com/version.txt)."
