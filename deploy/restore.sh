#!/usr/bin/env bash
# Zet een back-up terug.
#   sudo deploy/restore.sh /var/backups/padelcompetitie/padelcompetitie-20270101-033000.tar.gz [--met-env]
#
# Zonder --met-env blijft de huidige .env staan (handig bij herstel op dezelfde
# server). Gebruik --met-env bij herstel op een nieuwe server.
set -euo pipefail
. "$(dirname "$0")/config.sh"
require_root

ARCHIVE="$(realpath "${1:?Gebruik: deploy/restore.sh <back-upbestand.tar.gz> [--met-env]}")"
WITH_ENV="${2:-}"
cd "$APP_DIR"

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
tar -C "$TMP" -xzf "$ARCHIVE"
[ "$(sqlite3 "$TMP/padel.sqlite" 'PRAGMA integrity_check;')" = "ok" ] || { echo "Back-up is beschadigd" >&2; exit 1; }

DB="$(grep -E '^DB_DATABASE=' .env 2>/dev/null | cut -d= -f2- | tr -d '"' || true)"
DB="${DB:-$APP_DIR/storage/database/padel.sqlite}"

artisan down || true
trap 'artisan up; rm -rf "$TMP"' EXIT

# Huidige stand bewaren voor het geval dat.
[ -f "$DB" ] && cp "$DB" "$DB.voor-herstel-$(date +%Y%m%d-%H%M%S)"
rm -f "$DB-wal" "$DB-shm"
install -m 0660 -o "$APP_USER" -g "$APP_USER" "$TMP/padel.sqlite" "$DB"

rm -rf "$APP_DIR/storage/app/private"
tar -C "$APP_DIR/storage/app" -xf "$TMP/bestanden.tar"

if [ "$WITH_ENV" = "--met-env" ]; then
    cp "$TMP/env" "$APP_DIR/.env"
fi

bash deploy/permissions.sh
artisan migrate --force
artisan optimize
reload_fpm
echo "Hersteld uit $ARCHIVE"
