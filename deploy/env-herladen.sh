#!/usr/bin/env bash
# Laadt een gewijzigde .env (bijv. SMTP-gegevens) opnieuw in:
# bouwt de configuratiecache opnieuw op en herlaadt de PHP-FPM-pools.
#   sudo /var/www/padelcompetitie/deploy/env-herladen.sh
set -euo pipefail
. "$(dirname "$0")/config.sh"
require_root
cd "$APP_DIR"
bash deploy/permissions.sh
artisan optimize
reload_fpm
echo "Configuratie opnieuw geladen (PHP $PHP_VER)."
