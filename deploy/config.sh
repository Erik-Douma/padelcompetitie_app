#!/usr/bin/env bash
# Gedeelde instellingen voor alle scripts in deploy/. Pas hier aan, niet in de scripts.

APP_DIR="${APP_DIR:-/var/www/padelcompetitie}"
APP_USER="${APP_USER:-padelcompetitie}"     # eigen systeemgebruiker, niet www-data
SITE="${SITE:-padelcompetitie}"             # naam van Apache-site, FPM-pool, cron-bestand
PHP_VER="${PHP_VER:-8.4}"
# Altijd expliciet deze PHP-versie gebruiken: andere apps op de server kunnen
# een andere standaard-'php' hebben.
PHP_BIN="${PHP_BIN:-/usr/bin/php$PHP_VER}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/padelcompetitie}"

export APP_DIR APP_USER SITE PHP_VER PHP_BIN BACKUP_DIR

as_app() { runuser -u "$APP_USER" -- "$@"; }
artisan() { as_app "$PHP_BIN" "$APP_DIR/artisan" "$@"; }
composer_install() {
    COMPOSER_ALLOW_SUPERUSER=1 "$PHP_BIN" "$(command -v composer)" install \
        --no-dev --optimize-autoloader --no-interaction --working-dir="$APP_DIR"
}
require_root() { [ "$(id -u)" -eq 0 ] || { echo "Draai dit script als root (sudo)." >&2; exit 1; }; }

# Herlaadt Apache zonder lopende verbindingen van andere sites te onderbreken,
# en alleen als de complete configuratie geldig is.
reload_apache() { apache2ctl configtest && systemctl reload apache2; }
# Herlaadt alleen de configuratie van PHP-FPM; pools van andere apps draaien door.
reload_fpm() { "/usr/sbin/php-fpm$PHP_VER" -t && systemctl reload "php$PHP_VER-fpm"; }
