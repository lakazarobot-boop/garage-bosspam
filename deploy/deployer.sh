#!/usr/bin/env bash
# Déploie la version COMMISE de la branche main sur le serveur (aujourd'hui test.afskills.com chez WHC ; le jour du go
# du client, son domaine : seul le fichier de réglages change, pas ce script).
#
# Le serveur n'a besoin que de PHP 8.3 : la version est préparée ici (dépendances PHP sans les outils de
# développement, CSS et JavaScript compilés), puis envoyée par rsync sur SSH. Le .env du serveur, storage/
# (photos, journaux, sessions), bootstrap/cache et les fichiers de cPanel ne sont jamais envoyés ni effacés.
#
# Réglages, HORS Git (aucun secret ici) : ~/.config/lakazalor/garage-bosspam-serveur.env, droits 600 :
#   SSH_HOTE=victoriaweb.whc.ca   SSH_PORT=22   SSH_UTILISATEUR=<compte cPanel>
#   CHEMIN_APP=/home/<compte cPanel>/test.afskills.com   PHP_BIN=/opt/alt/php83/usr/bin/php
#   SSH_CLE=~/.ssh/garage_bosspam_deploiement   (clé autorisée dans cPanel → Accès SSH)
#   URL_SITE=https://test.afskills.com
#
# Usage :
#   bash deploy/deployer.sh --essai      montre ce qui serait envoyé, ne change rien
#   bash deploy/deployer.sh              déploie (mise à jour : copie de la base, migrations, caches)
#   bash deploy/deployer.sh --premier    PREMIER déploiement seulement : crée aussi le compte du propriétaire (.env)
set -euo pipefail
cd "$(dirname "$0")/.."

REGLAGES="${REGLAGES:-$HOME/.config/lakazalor/garage-bosspam-serveur.env}"
[ -f "$REGLAGES" ] || { echo "Réglages introuvables : $REGLAGES (voir l'en-tête du script)."; exit 1; }
# shellcheck disable=SC1090
source "$REGLAGES"
: "${SSH_HOTE:?}" "${SSH_PORT:?}" "${SSH_UTILISATEUR:?}" "${CHEMIN_APP:?}" "${PHP_BIN:?}" "${SSH_CLE:?}" "${URL_SITE:?}"

ESSAI=0; PREMIER=0
for arg in "$@"; do
    case "$arg" in
        --essai) ESSAI=1 ;;
        --premier) PREMIER=1 ;;
        *) echo "Option inconnue : $arg"; exit 1 ;;
    esac
done

# 1. Seulement ce qui est commis sur main : jamais un fichier en cours d'écriture.
[ "$(git rev-parse --abbrev-ref HEAD)" = "main" ] || { echo "Pas sur la branche main : arrêt."; exit 1; }
[ -z "$(git status --porcelain)" ] || { echo "Des changements ne sont pas commis : arrêt."; exit 1; }
VERSION="$(git rev-parse --short HEAD)"

SSH_CMD="ssh -p $SSH_PORT -i ${SSH_CLE/#\~/$HOME} -o IdentitiesOnly=yes"
DISTANT="$SSH_UTILISATEUR@$SSH_HOTE"

# 2. Le serveur doit avoir son .env (créé à la main depuis deploy/env.serveur.exemple).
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

# 3b. cPanel note la version de PHP du site dans le .htaccess de sa racine (« cPanel-generated handler ») : ce bloc
#     est repris du serveur et remis en tête de nos .htaccess, sinon l'envoi l'effacerait (et PHP changerait).
for HT in .htaccess public/.htaccess; do
    BLOC="$($SSH_CMD "$DISTANT" "sed -n '/# php -- BEGIN cPanel-generated handler/,/# php -- END cPanel-generated handler/p' '$CHEMIN_APP/$HT' 2>/dev/null" || true)"
    if [ -n "$BLOC" ]; then
        { printf '%s\n\n' "$BLOC"; cat "$TMP/$HT"; } > "$TMP/$HT.nouveau" && mv "$TMP/$HT.nouveau" "$TMP/$HT"
        echo "Bloc PHP de cPanel gardé dans $HT."
    fi
done

# 3c. rsync donne au dossier du site les droits du dossier temporaire (700 : fermé au serveur Web, tout le site en 404
#     — vu le 18/11 sur WHC). On garde ceux que l'hébergeur a mis (750, groupe nobody, chez cPanel).
MODE_SITE="$($SSH_CMD "$DISTANT" "stat -c %a '$CHEMIN_APP'")"
chmod "$MODE_SITE" "$TMP"

# 4. Envoyer (rsync --delete : le serveur reçoit exactement la version, sauf les exclusions).
RSYNC_OPTS=(-az --delete --exclude-from=deploy/rsync-exclusions.txt -e "$SSH_CMD")
if [ "$ESSAI" = 1 ]; then
    LISTE="$(mktemp)"
    rsync "${RSYNC_OPTS[@]}" --dry-run --itemize-changes "$TMP/" "$DISTANT:$CHEMIN_APP/" > "$LISTE"
    echo "$(wc -l < "$LISTE") changement(s), dont $(grep -c '^\*deleting' "$LISTE" || true) suppression(s) :"
    head -200 "$LISTE"; rm -f "$LISTE"
    echo "Essai seulement : rien n'a été envoyé (version $VERSION)."
    exit 0
fi
rsync "${RSYNC_OPTS[@]}" "$TMP/" "$DISTANT:$CHEMIN_APP/"

# 5. Sur le serveur : maintenance le temps des migrations, caches, puis remise en ligne (même en cas d'échec).
$SSH_CMD "$DISTANT" bash -s -- "$CHEMIN_APP" "$PHP_BIN" "$PREMIER" <<'SUR_LE_SERVEUR'
set -euo pipefail
cd "$1"; PHP="$2"; PREMIER="$3"
mkdir -p storage/app/private storage/app/sauvegardes storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chmod -R u+rwX,go-w storage bootstrap/cache
# Premier passage : la clé de chiffrement de l'application est créée sur le serveur, jamais transmise.
grep -q '^APP_KEY=base64:' .env || "$PHP" artisan key:generate --force
# Copie de la base AVANT les migrations (les 10 dernières sont gardées) : un retour arrière reste possible.
val() { grep -E "^$1=" .env | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
if [ "$PREMIER" != 1 ]; then
    MYSQL_PWD="$(val DB_PASSWORD)" mysqldump -h "$(val DB_HOST)" -u "$(val DB_USERNAME)" --single-transaction --no-tablespaces "$(val DB_DATABASE)" \
        > "storage/app/sauvegardes/avant-deploiement-$(date +%Y%m%d-%H%M%S).sql"
    ls -1t storage/app/sauvegardes/avant-deploiement-*.sql | tail -n +11 | xargs -r rm -f
fi
"$PHP" artisan down --retry=30 || true
trap '"$PHP" artisan up' EXIT
if [ "$PREMIER" = 1 ]; then
    "$PHP" artisan migrate --force --seed
else
    "$PHP" artisan migrate --force
fi
"$PHP" artisan optimize
SUR_LE_SERVEUR

echo "Déployé : version $VERSION sur $URL_SITE (vérifier : $URL_SITE/version.txt)."
