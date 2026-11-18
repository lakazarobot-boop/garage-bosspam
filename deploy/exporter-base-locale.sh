#!/usr/bin/env bash
# OPTION B (voir deploy/LISEZMOI.md) : exporter la base LOCALE et ses photos pour les reprendre sur la démo, au lieu
# de partir de données de démonstration neuves (option A, recommandée).
#
# ⚠️ La base locale ne contient que des données FICTIVES (Loi 25 : jamais de vraie personne), mais elle emporte aussi
# les comptes d'essai et leurs mots de passe (empreintes) : ils marcheront sur la démo avec les mêmes mots de passe
# qu'en local. Sont laissés de côté : sessions, caches, files d'attente et jetons (mot de passe oublié, invitations).
#
# Usage : bash deploy/exporter-base-locale.sh   → storage/app/export-demo/<date>/ (base.sql + photos.tar.gz), hors Git
set -euo pipefail
cd "$(dirname "$0")/.."
MYSQL_BIN="${MYSQL_BIN:-/Applications/MAMP/Library/bin/mysql80/bin}"
BASE="${BASE:-garage_bosspam}"
SORTIE="storage/app/export-demo/$(date +%Y-%m-%d-%H%M)"
mkdir -p "$SORTIE"

IGNORER=()
for t in cache cache_locks sessions jobs job_batches failed_jobs password_reset_tokens client_password_reset_tokens user_invitation_tokens; do
    IGNORER+=("--ignore-table=$BASE.$t")
done

# Structure de TOUTES les tables (les tables ignorées arrivent vides), puis les données des autres.
"$MYSQL_BIN/mysqldump" -h127.0.0.1 -P8889 -uroot -proot --single-transaction --no-data --skip-add-drop-table "$BASE" 2>/dev/null \
    | sed 's/^CREATE TABLE /CREATE TABLE IF NOT EXISTS /' > "$SORTIE/base.sql"
"$MYSQL_BIN/mysqldump" -h127.0.0.1 -P8889 -uroot -proot --single-transaction --no-create-info --skip-triggers "${IGNORER[@]}" "$BASE" 2>/dev/null >> "$SORTIE/base.sql"

# Photos (véhicules, rendez-vous, demandes) : rangées hors du site public, dans storage/app/private.
tar -czf "$SORTIE/photos.tar.gz" -C storage/app private

echo "Export prêt dans $SORTIE :"
ls -lh "$SORTIE"
echo "Sur le serveur, base VIDE (avant toute migration) : mysql -u<utilisateur> -p <base> < base.sql ; puis"
echo "tar -xzf photos.tar.gz -C <application>/storage/app ; puis bash deploy/deployer.sh (sans --semer)."
