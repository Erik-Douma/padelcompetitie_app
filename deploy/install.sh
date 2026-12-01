#!/usr/bin/env bash
# Eerste installatie (en herinstallatie) van Padelteam De Vliegende Bal op de VPS.
#
# Opzet, gelijk aan de andere sites op deze server:
#   - de app draait als http-backend op poort 8007 (alleen bereikbaar via 127.0.0.1),
#     met een eigen systeemgebruiker en een eigen PHP-FPM-pool;
#   - een aparte proxy-vhost op 80/443 (zz-<domein>-proxy, via deploy/proxy-https.sh)
#     regelt het certificaat en stuurt door naar 127.0.0.1:8007.
#
# Gebruik (als root, met de code al in /var/www/padelcompetitie):
#   sudo deploy/install.sh <e-mailadres beheerder> [domein] [poort]
#   standaard domein: padelcompetitie.erikdouma.nl   standaard poort: 8007
#
# Veilig om opnieuw te draaien: .env en database blijven behouden.
# Raakt geen andere sites aan: bewerkt ports.conf niet, schakelt niets uit,
# en herlaadt Apache alleen na een geslaagde configtest.
#   SKIP_PROXY=1  sla het aanmaken van de proxy-vhost en het certificaat over
set -euo pipefail
. "$(dirname "$0")/config.sh"
require_root

ADMIN_EMAIL="${1:?Gebruik: deploy/install.sh <e-mailadres beheerder> [domein] [poort]}"
DOMAIN="${2:-padelcompetitie.erikdouma.nl}"
PORT="${3:-8007}"
[[ "$PORT" =~ ^[0-9]+$ ]] || { echo "Poort moet een getal zijn: $PORT" >&2; exit 1; }
[ -f "$APP_DIR/artisan" ] || { echo "Code niet gevonden in $APP_DIR (eerst git clone)." >&2; exit 1; }
cd "$APP_DIR"

info() { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m[!]\033[0m %s\n' "$*"; }
die()  { printf '\033[1;31m[x]\033[0m %s\n' "$*" >&2; exit 1; }
APACHE_RESTART=0

# --------------------------------------------------------------------------- #
info "Controles vooraf"
# --------------------------------------------------------------------------- #
command -v apache2ctl >/dev/null || die "Apache2 niet gevonden."
apt-cache policy "php$PHP_VER-fpm" | grep -q 'Candidate: [0-9]' \
    || die "php$PHP_VER-fpm is niet beschikbaar op deze Debian-versie ($(cat /etc/debian_version)). Laravel 13 vereist PHP 8.3+; Debian 13 levert 8.4."

# Poort al in gebruik door een andere site?
other="$(grep -lE "^[[:space:]]*<VirtualHost[^>]*:${PORT}>" /etc/apache2/sites-enabled/*.conf 2>/dev/null \
        | grep -v "/${SITE}.conf$" || true)"
[ -z "$other" ] || die "Poort $PORT wordt al gebruikt door: $other"

# --------------------------------------------------------------------------- #
info "Ontbrekende pakketten installeren (bestaande worden niet bijgewerkt)"
# --------------------------------------------------------------------------- #
PKGS=("php$PHP_VER-fpm" "php$PHP_VER-cli" "php$PHP_VER-sqlite3" "php$PHP_VER-mbstring" "php$PHP_VER-xml"
      "php$PHP_VER-curl" "php$PHP_VER-gd" "php$PHP_VER-gmp" "php$PHP_VER-intl" "php$PHP_VER-bcmath"
      "php$PHP_VER-zip" composer sqlite3 acl unzip git cron curl)
MISSING=()
for p in "${PKGS[@]}"; do dpkg -s "$p" >/dev/null 2>&1 || MISSING+=("$p"); done
if [ "${#MISSING[@]}" -gt 0 ]; then
    apt-get update -qq
    apt-get install -y --no-upgrade "${MISSING[@]}"
fi

# --------------------------------------------------------------------------- #
info "Systeemgebruiker $APP_USER"
# --------------------------------------------------------------------------- #
id -u "$APP_USER" >/dev/null 2>&1 \
    || adduser --system --group --no-create-home --home "$APP_DIR" --shell /usr/sbin/nologin "$APP_USER"

# --------------------------------------------------------------------------- #
info "PHP-afhankelijkheden (zonder ontwikkelpakketten, met PHP $PHP_VER)"
# --------------------------------------------------------------------------- #
composer_install

# --------------------------------------------------------------------------- #
info "Configuratie (.env)"
# --------------------------------------------------------------------------- #
if [ ! -f .env ]; then
    cp .env.example .env
    sed -i "s#^APP_URL=.*#APP_URL=https://$DOMAIN#" .env
    sed -i "s#^VAPID_SUBJECT=.*#VAPID_SUBJECT=\"mailto:$ADMIN_EMAIL\"#" .env
    NEW_ENV=1
fi
# Als root: .env is daarna alleen-lezen voor de app.
grep -q '^APP_KEY=base64:' .env || "$PHP_BIN" artisan key:generate --force
if ! grep -q '^VAPID_PUBLIC_KEY=.\+' .env; then
    KEYS="$("$PHP_BIN" artisan padel:vapid --no-interaction)"
    sed -i "s#^VAPID_PUBLIC_KEY=.*#$(echo "$KEYS" | grep '^VAPID_PUBLIC_KEY=')#" .env
    sed -i "s#^VAPID_PRIVATE_KEY=.*#$(echo "$KEYS" | grep '^VAPID_PRIVATE_KEY=')#" .env
fi
deploy/permissions.sh

# --------------------------------------------------------------------------- #
info "Database en caches"
# --------------------------------------------------------------------------- #
artisan migrate --force
artisan db:seed --force
artisan optimize

# --------------------------------------------------------------------------- #
info "PHP-FPM-pool $SITE (eigen socket, andere pools blijven draaien)"
# --------------------------------------------------------------------------- #
POOL="/etc/php/$PHP_VER/fpm/pool.d/$SITE.conf"
if ! cmp -s deploy/php-fpm/padelcompetitie.conf "$POOL"; then
    [ -f "$POOL" ] && cp -p "$POOL" "$POOL.vorige"
    install -m 0644 deploy/php-fpm/padelcompetitie.conf "$POOL"
    if ! "/usr/sbin/php-fpm$PHP_VER" -t; then
        if [ -f "$POOL.vorige" ]; then mv "$POOL.vorige" "$POOL"; else rm -f "$POOL"; fi
        die "PHP-FPM-configuratie ongeldig; pool teruggezet."
    fi
fi
systemctl enable --now "php$PHP_VER-fpm" >/dev/null
systemctl reload "php$PHP_VER-fpm"

# --------------------------------------------------------------------------- #
info "Apache: backend-vhost op poort $PORT"
# --------------------------------------------------------------------------- #
for m in proxy_fcgi setenvif headers remoteip dir mime deflate; do
    if ! a2query -m "$m" >/dev/null 2>&1; then a2enmod -q "$m"; APACHE_RESTART=1; fi
done

# Listen-regel: bestaat die al (ports.conf of elders), dan blijft alles zoals het is.
# Anders een eigen conf-bestand; ports.conf wordt nooit bewerkt.
if ! grep -qE "^[[:space:]]*Listen[[:space:]]+([^[:space:]]*:)?${PORT}([[:space:]]|$)" \
        /etc/apache2/ports.conf /etc/apache2/conf-enabled/*.conf /etc/apache2/sites-enabled/*.conf 2>/dev/null; then
    echo "Listen 127.0.0.1:${PORT}" > "/etc/apache2/conf-available/${SITE}-listen.conf"
    a2enconf -q "${SITE}-listen"
    APACHE_RESTART=1
    info "Listen 127.0.0.1:${PORT} toegevoegd via conf-available/${SITE}-listen.conf"
fi

VHOST="/etc/apache2/sites-available/${SITE}.conf"
RENDERED="$(mktemp)"
sed -e "s#^Define PC_PORT .*#Define PC_PORT ${PORT}#" -e "s#^Define PC_ROOT .*#Define PC_ROOT ${APP_DIR}#" \
    deploy/apache/padelcompetitie-backend.conf > "$RENDERED"
VHOST_BACKUP=""
if ! cmp -s "$RENDERED" "$VHOST"; then
    [ -f "$VHOST" ] && { VHOST_BACKUP="$(mktemp)"; cp -p "$VHOST" "$VHOST_BACKUP"; }
    install -m 0644 "$RENDERED" "$VHOST"
fi
rm -f "$RENDERED"
a2ensite -q "$SITE"

if ! apache2ctl configtest; then
    if [ -n "$VHOST_BACKUP" ]; then cp -p "$VHOST_BACKUP" "$VHOST"; else a2dissite -q "$SITE"; rm -f "$VHOST"; fi
    die "Apache configtest faalde; vorige toestand teruggezet, Apache NIET herladen."
fi
rm -f "$VHOST_BACKUP"
if [ "$APACHE_RESTART" -eq 1 ]; then systemctl restart apache2; else systemctl reload apache2; fi

# Werkt de backend? (via localhost, met het echte domein als Host)
sleep 1
code="$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $DOMAIN" "http://127.0.0.1:${PORT}/inloggen" || true)"
[ "$code" = "200" ] && info "Backend antwoordt op 127.0.0.1:${PORT} (HTTP 200)" \
                    || warn "Backend gaf HTTP '${code}' op 127.0.0.1:${PORT}/inloggen; zie storage/logs en ${APACHE_LOG_DIR:-/var/log/apache2}/${SITE}-error.log"

# --------------------------------------------------------------------------- #
info "Geplande taken en back-upmap"
# --------------------------------------------------------------------------- #
install -m 0644 deploy/cron/padelcompetitie "/etc/cron.d/$SITE"
install -d -m 0700 "$BACKUP_DIR"

# --------------------------------------------------------------------------- #
if [ "${SKIP_PROXY:-0}" != "1" ]; then
    info "Publieke kant: proxy-vhost en certificaat voor $DOMAIN"
    if ! EMAIL="$ADMIN_EMAIL" bash deploy/proxy-https.sh "$DOMAIN" "$PORT"; then
        warn "Proxy/HTTPS niet (volledig) gelukt; zie de melding hierboven en draai daarna:"
        warn "  sudo EMAIL=$ADMIN_EMAIL bash $APP_DIR/deploy/proxy-https.sh $DOMAIN $PORT"
    fi
fi

cat <<EOF

Klaar. Nog te doen:
  1. SMTP invullen:          nano $APP_DIR/.env   (regels MAIL_...)
     en daarna laden:        sudo runuser -u $APP_USER -- $PHP_BIN $APP_DIR/artisan optimize && sudo systemctl reload php$PHP_VER-fpm
  2. Eerste aanvoerder:      sudo runuser -u $APP_USER -- $PHP_BIN $APP_DIR/artisan padel:create-captain
  3. Openen:                 https://$DOMAIN
EOF
[ "${NEW_ENV:-0}" = "1" ] && echo "  (.env is nieuw aangemaakt vanuit .env.example)"
exit 0
