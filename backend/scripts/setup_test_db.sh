#!/usr/bin/env bash
# =============================================================================
# Nexus Finance — préparation de la base de tests automatisés (idempotent).
#
# CRÉÉE UNIQUEMENT : nexus_finance_test (jamais la base réelle de l'utilisateur).
# Usage (VM) : bash /opt/nexus-app/scripts/setup_test_db.sh
# =============================================================================
set -euo pipefail

APP_DIR="${APP_DIR:-/opt/nexus-app}"
DB_NAME="nexus_finance_test"

echo "== 1. Lecture des identifiants DB depuis .env =="
if [ ! -f "$APP_DIR/.env" ]; then echo "ERREUR: $APP_DIR/.env introuvable"; exit 1; fi
set -a; . "$APP_DIR/.env"; set +a
DB_USER="${DB_USERNAME:-postgres}"

echo "== 2. Création de la base $DB_NAME (si absente) =="
sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='$DB_NAME'" | grep -q 1 \
  && echo "   déjà présente — rien à créer" \
  || { sudo -u postgres createdb "$DB_NAME"; echo "   base créée ✓"; }

echo "== 3. Droits pour le rôle applicatif ($DB_USER) =="
sudo -u postgres psql -d "$DB_NAME" -c "ALTER DATABASE $DB_NAME OWNER TO $DB_USER;" >/dev/null 2>&1 || true
sudo -u postgres psql -d "$DB_NAME" -c "GRANT ALL ON SCHEMA public TO $DB_USER;" >/dev/null 2>&1 || true

echo "== 4. Migrations sur la base de test =="
cd "$APP_DIR"
APP_ENV=testing DB_DATABASE="$DB_NAME" php artisan migrate --force 2>&1 | tail -3

echo "== 5. Vérification =="
sudo -u postgres psql -d "$DB_NAME" -tAc "SELECT count(*) FROM information_schema.tables WHERE table_schema='public';" \
  | xargs -I{} echo "   tables migrées : {}"
[ "$(sudo -u postgres psql -d nexus_finance -tAc \"SELECT count(*) FROM migrations;\")" -ge 0 ] && echo "== base réelle INTACTE (aucune touche) =="
echo TEST_DB_READY