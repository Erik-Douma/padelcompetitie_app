#!/usr/bin/env bash
# Werkt de app bij naar de nieuwste versie uit Git.
#   sudo /var/www/padelcompetitie/deploy/update.sh
set -euo pipefail
. "$(dirname "$0")/config.sh"
require_root
cd "$APP_DIR"

echo "==> Back-up vooraf"
bash deploy/backup.sh

echo "==> Onderhoudsmodus"
artisan down --retry=30 || true
trap 'artisan up' EXIT

echo "==> Code ophalen"
git pull --ff-only

echo "==> Afhankelijkheden"
composer_install
bash deploy/permissions.sh

echo "==> Database en caches"
artisan migrate --force
artisan optimize:clear >/dev/null
artisan optimize

echo "==> PHP-FPM-pool en cron (PHP $PHP_VER)"
install_fpm_pool
install_cron

echo "Bijgewerkt naar: $(git log -1 --format='%h %s')"
