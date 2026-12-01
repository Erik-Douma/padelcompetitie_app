#!/usr/bin/env bash
# Zet eigenaar en rechten goed. Wordt aangeroepen door install.sh en update.sh.
#
# - Code is van root en voor de app alleen-lezen (groep padelteam).
# - Alleen storage/ en bootstrap/cache/ zijn schrijfbaar voor de app.
# - Apache (www-data) mag alleen door de app-map heen en public/ lezen;
#   .env, database en foto's zijn voor Apache onbereikbaar.
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/padelteam}"
APP_USER="${APP_USER:-padelteam}"

chown -R root:"$APP_USER" "$APP_DIR"
find "$APP_DIR" -path "$APP_DIR/.git" -prune -o -type d -exec chmod 750 {} +
find "$APP_DIR" -path "$APP_DIR/.git" -prune -o -type f -exec chmod 640 {} +
chmod 750 "$APP_DIR/artisan" "$APP_DIR"/deploy/*.sh
[ -d "$APP_DIR/vendor/bin" ] && find "$APP_DIR/vendor/bin" -type f -exec chmod 750 {} +

mkdir -p "$APP_DIR/storage/database" "$APP_DIR/storage/app/private/avatars" "$APP_DIR/storage/logs" \
         "$APP_DIR/storage/framework/"{cache/data,sessions,views} "$APP_DIR/bootstrap/cache"
chown -R "$APP_USER:$APP_USER" "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
chmod -R u+rwX,g+rwX,o-rwx "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"

[ -f "$APP_DIR/.env" ] && chown root:"$APP_USER" "$APP_DIR/.env" && chmod 640 "$APP_DIR/.env"

setfacl -b "$APP_DIR"
setfacl -m u:www-data:x "$APP_DIR"
setfacl -R -m u:www-data:rX "$APP_DIR/public"
setfacl -R -d -m u:www-data:rX "$APP_DIR/public"
