#!/usr/bin/env bash
# Draait een artisan-commando met de juiste PHP-versie, als de app-gebruiker.
#   sudo /var/www/padelcompetitie/deploy/artisan.sh padel:create-captain
#   sudo /var/www/padelcompetitie/deploy/artisan.sh schedule:list
# Met --root als eerste argument draait het als root; nodig voor commando's die
# in de (alleen-lezen) code schrijven, zoals padel:icons:
#   sudo /var/www/padelcompetitie/deploy/artisan.sh --root padel:icons
set -euo pipefail
. "$(dirname "$0")/config.sh"
require_root
cd "$APP_DIR"

if [ "${1:-}" = "--root" ]; then
    shift
    "$PHP_BIN" artisan "$@"
    bash deploy/permissions.sh
else
    artisan "$@"
fi
