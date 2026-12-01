#!/usr/bin/env bash
# Back-up van database, profielfoto's en .env naar /var/backups/padelteam.
# Draait dagelijks via /etc/cron.d/padelteam; handmatig: sudo deploy/backup.sh
#
# De database wordt met sqlite3 ".backup" gekopieerd; dat is veilig terwijl
# de app draait (ook in WAL-modus). Bewaartermijn: KEEP_DAYS dagen.
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/padelteam}"
DEST="${BACKUP_DIR:-/var/backups/padelteam}"
KEEP_DAYS="${KEEP_DAYS:-30}"

DB="$(grep -E '^DB_DATABASE=' "$APP_DIR/.env" | cut -d= -f2- | tr -d '"' || true)"
DB="${DB:-$APP_DIR/storage/database/padel.sqlite}"
STAMP="$(date +%Y%m%d-%H%M%S)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
umask 077
install -d -m 0700 "$DEST"

sqlite3 "$DB" ".backup '$TMP/padel.sqlite'"
[ "$(sqlite3 "$TMP/padel.sqlite" 'PRAGMA integrity_check;')" = "ok" ] || { echo "Integriteitscontrole mislukt" >&2; exit 1; }

cp "$APP_DIR/.env" "$TMP/env"
tar -C "$APP_DIR/storage/app" -cf "$TMP/bestanden.tar" private
tar -C "$TMP" -czf "$DEST/padelteam-$STAMP.tar.gz" padel.sqlite env bestanden.tar

find "$DEST" -name 'padelteam-*.tar.gz' -mtime +"$KEEP_DAYS" -delete
echo "$(date -Is) back-up gemaakt: $DEST/padelteam-$STAMP.tar.gz"
