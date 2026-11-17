#!/usr/bin/env bash
# Recette des 15 critères (cahier § 9) dans de vrais navigateurs : les parcours des étapes 1 à 6, chacun sur une
# base RESTAURÉE avant et après (ils écrivent), puis axe-core (critère 14) et, si LIGHTHOUSE_DIR est donné,
# Lighthouse (score ≥ 95). La partie automatique du critère 15 (destructions) est couverte par
# tests/Feature/ConservationTest.php (horloge simulée) ; le parcours de l'étape 6 montre la page « Conservation ».
#
# Prérequis : MAMP (MySQL 8889) ; prévisualisations garage-bosspam (8020), garage-bosspam-parallele (8021),
# mailpit (8025) ; un jour ouvert (mardi à vendredi) avant 17 h. Comptes lus dans le .env par chaque script.
# Usage : bash tests/a11y/recette.sh <dossier-de-sortie>
set -u
cd "$(dirname "$0")/../.."
SORTIE="${1:-storage/app/recette}"
MYSQL=/Applications/MAMP/Library/bin/mysql80/bin
mkdir -p "$SORTIE"
SAUVEGARDE="$SORTIE/base-avant-recette.sql"
"$MYSQL/mysqldump" -h127.0.0.1 -P8889 -uroot -proot --single-transaction --routines garage_bosspam > "$SAUVEGARDE" 2>/dev/null
restaurer() { "$MYSQL/mysql" -h127.0.0.1 -P8889 -uroot -proot garage_bosspam < "$SAUVEGARDE" 2>/dev/null; }
# Les photos déposées par les parcours (étape 3) : retirées après, comme la base.
avant=$(find storage/app/private -type f | sort)

bilan=()
for etape in 1 2 3 4 5 6; do
    restaurer
    journal="$SORTIE/parcours-etape$etape.txt"
    node "tests/a11y/parcours-etape$etape.mjs" "$SORTIE/captures-etape$etape" > "$journal" 2>&1
    code=$?
    bons=$(grep -c '^✅' "$journal"); rates=$(grep -c '^❌' "$journal")
    bilan+=("étape $etape : $bons réussie(s), $rates ratée(s), code $code")
done
restaurer
comm -13 <(echo "$avant") <(find storage/app/private -type f | sort) | xargs -I{} rm -f "{}"

node tests/a11y/contrastes.mjs > "$SORTIE/axe.txt" 2>&1
code=$?
bilan+=("axe-core : $(grep -c '^✅' "$SORTIE/axe.txt") contrôle(s) sans violation, code $code")
if [ -n "${LIGHTHOUSE_DIR:-}" ]; then
    node tests/a11y/lighthouse.mjs > "$SORTIE/lighthouse.txt" 2>&1
    bilan+=("Lighthouse : $(tail -1 "$SORTIE/lighthouse.txt")")
fi

printf '%s\n' "${bilan[@]}" | tee "$SORTIE/bilan.txt"
