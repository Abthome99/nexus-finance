#!/usr/bin/env bash
# Sauvegarde PostgreSQL de NEXUS Finance (lecture des identifiants dans .env).
set -euo pipefail
APP=/opt/nexus-app
ENVF="$APP/.env"
DIR=/var/backups/nexus
mkdir -p "$DIR"
[ -f "$ENVF" ] || { echo "CRITICAL: $ENVF introuvable" >&2; exit 1; }
DB_USER=$(grep '^DB_USERNAME=' "$ENVF" | cut -d= -f2)
DB_PASS=$(grep '^DB_PASSWORD=' "$ENVF" | cut -d= -f2)
DB_NAME=$(grep '^DB_DATABASE=' "$ENVF" | cut -d= -f2)
STAMP=$(date +%Y%m%d_%H%M%S)
export PGPASSWORD="$DB_PASS"
pg_dump -h 127.0.0.1 -U "$DB_USER" "$DB_NAME" | gzip > "$DIR/nexus_$STAMP.sql.gz"
find "$DIR" -name 'nexus_*.sql.gz' -mtime +14 -delete
{ echo "$(date '+%F %T') OK nexus_$STAMP.sql.gz $(du -h "$DIR/nexus_$STAMP.sql.gz" | cut -f1)" >> "$DIR/backup.log"; }
echo "Sauvegarde $STAMP terminée."
