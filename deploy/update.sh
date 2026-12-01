#!/usr/bin/env bash
# Werkt de app bij naar de nieuwste versie uit Git.
#   sudo /var/www/padelteam/deploy/update.sh
set -euo pipefail

APP_DIR=/var/www/padelteam
APP_USER=padelteam
PHP_VER=8.4
export APP_DIR APP_USER
[ "$(id -u)" -eq 0 ] || { echo "Draai dit script als root (sudo)." >&2; exit 1; }
cd "$APP_DIR"
as_app() { runuser -u "$APP_USER" -- "$@"; }

echo "==> Back-up vooraf"
deploy/backup.sh

echo "==> Onderhoudsmodus"
as_app php artisan down --retry=30 || true
trap 'as_app php artisan up' EXIT

echo "==> Code ophalen"
git pull --ff-only

echo "==> Afhankelijkheden"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction
deploy/permissions.sh

echo "==> Database en caches"
as_app php artisan migrate --force
as_app php artisan optimize:clear >/dev/null
as_app php artisan optimize
systemctl reload "php$PHP_VER-fpm"

echo "Bijgewerkt naar: $(git log -1 --format='%h %s')"
