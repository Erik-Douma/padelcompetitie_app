#!/usr/bin/env bash
# Gedeelde instellingen voor alle scripts in deploy/. Pas hier aan, niet in de scripts.

APP_DIR="${APP_DIR:-/var/www/padelcompetitie}"
APP_USER="${APP_USER:-padelcompetitie}"     # eigen systeemgebruiker, niet www-data
SITE="${SITE:-padelcompetitie}"             # naam van Apache-site, FPM-pool, cron-bestand
PHP_MIN="8.4"                               # composer.lock is opgelost voor PHP 8.4.1+

# PHP-versie: dezelfde als de 'php' die al op de server staat (net als de andere
# sites), mits >= PHP_MIN. Anders de nieuwste die apt aanbiedt. Overschrijven kan
# met PHP_VER=8.5 voor het commando.
detect_php_ver() {
    local v=""
    if command -v php >/dev/null 2>&1; then
        v="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;' 2>/dev/null || true)"
        if [ -n "$v" ] && dpkg --compare-versions "$v" ge "$PHP_MIN"; then echo "$v"; return; fi
    fi
    for c in 8.6 8.5 8.4; do
        if [ -x "/usr/sbin/php-fpm$c" ] || apt-cache policy "php$c-fpm" 2>/dev/null | grep -q 'Candidate: [0-9]'; then
            echo "$c"; return
        fi
    done
    echo "${v:-onbekend}"
}
PHP_VER="${PHP_VER:-$(detect_php_ver)}"
# Altijd expliciet deze PHP-versie gebruiken: andere apps op de server kunnen
# een andere standaard-'php' hebben.
PHP_BIN="${PHP_BIN:-/usr/bin/php$PHP_VER}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/padelcompetitie}"

export APP_DIR APP_USER SITE PHP_MIN PHP_VER PHP_BIN BACKUP_DIR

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

# Installeert de eigen pool voor de huidige PHP-versie. Een pool van een eerdere
# PHP-versie (Debian testing wisselt soms) wordt opgeruimd, anders zouden twee
# FPM-versies dezelfde socket claimen.
install_fpm_pool() {
    local pool="/etc/php/$PHP_VER/fpm/pool.d/$SITE.conf" src="$APP_DIR/deploy/php-fpm/padelcompetitie.conf" old
    for old in /etc/php/*/fpm/pool.d/"$SITE.conf"; do
        [ -f "$old" ] && [ "$old" != "$pool" ] || continue
        local v="${old#/etc/php/}"; v="${v%%/*}"
        rm -f "$old"
        systemctl reload "php$v-fpm" 2>/dev/null || true
        echo "Oude pool voor PHP $v verwijderd."
    done
    if ! cmp -s "$src" "$pool"; then
        [ -f "$pool" ] && cp -p "$pool" "$pool.vorige"
        install -m 0644 "$src" "$pool"
        if ! "/usr/sbin/php-fpm$PHP_VER" -t; then
            if [ -f "$pool.vorige" ]; then mv "$pool.vorige" "$pool"; else rm -f "$pool"; fi
            echo "PHP-FPM-configuratie ongeldig; pool teruggezet." >&2
            return 1
        fi
        rm -f "$pool.vorige"
    fi
    systemctl enable --now "php$PHP_VER-fpm" >/dev/null
    systemctl reload "php$PHP_VER-fpm"
}

# Cron met de gekozen PHP-versie (andere apps kunnen een andere standaard-php hebben).
install_cron() {
    sed "s#/usr/bin/php8\.4#$PHP_BIN#g" "$APP_DIR/deploy/cron/padelcompetitie" > "/etc/cron.d/$SITE"
    chmod 0644 "/etc/cron.d/$SITE"
}
