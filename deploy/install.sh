#!/usr/bin/env bash
# Eerste installatie van Padelteam De Vliegende Bal op Debian 13 (trixie).
#
# Gebruik (als root, met de code al in /var/www/padelteam):
#   deploy/install.sh padel.jouwdomein.nl aanvoerder@jouwdomein.nl
#
# Het script is veilig om nogmaals te draaien: een bestaande .env en database
# blijven behouden. Zet SKIP_CERTBOT=1 als je zelf voor een certificaat zorgt.
set -euo pipefail

DOMAIN="${1:?Gebruik: deploy/install.sh <domeinnaam> <e-mailadres beheerder>}"
ADMIN_EMAIL="${2:?Gebruik: deploy/install.sh <domeinnaam> <e-mailadres beheerder>}"
APP_DIR=/var/www/padelteam
APP_USER=padelteam
PHP_VER=8.4
export APP_DIR APP_USER

[ "$(id -u)" -eq 0 ] || { echo "Draai dit script als root (sudo)." >&2; exit 1; }
[ -f "$APP_DIR/artisan" ] || { echo "Code niet gevonden in $APP_DIR." >&2; exit 1; }
cd "$APP_DIR"
as_app() { runuser -u "$APP_USER" -- "$@"; }

echo "==> Pakketten installeren"
apt-get update
apt-get install -y apache2 "php$PHP_VER-fpm" "php$PHP_VER-cli" "php$PHP_VER-sqlite3" "php$PHP_VER-mbstring" \
    "php$PHP_VER-xml" "php$PHP_VER-curl" "php$PHP_VER-gd" "php$PHP_VER-gmp" "php$PHP_VER-intl" \
    "php$PHP_VER-bcmath" "php$PHP_VER-zip" composer sqlite3 acl certbot unzip git

echo "==> Systeemgebruiker $APP_USER"
id -u "$APP_USER" >/dev/null 2>&1 || adduser --system --group --no-create-home --home "$APP_DIR" --shell /usr/sbin/nologin "$APP_USER"

echo "==> PHP-afhankelijkheden (zonder ontwikkelpakketten)"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction

echo "==> Configuratie (.env)"
if [ ! -f .env ]; then
    cp .env.example .env
    sed -i "s#^APP_URL=.*#APP_URL=https://$DOMAIN#" .env
    sed -i "s#^VAPID_SUBJECT=.*#VAPID_SUBJECT=\"mailto:$ADMIN_EMAIL\"#" .env
    NEW_ENV=1
fi
# Als root, want .env is daarna alleen-lezen voor de app.
grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force
if ! grep -q '^VAPID_PUBLIC_KEY=.\+' .env; then
    KEYS="$(php artisan padel:vapid --no-interaction)"
    sed -i "s#^VAPID_PUBLIC_KEY=.*#$(echo "$KEYS" | grep '^VAPID_PUBLIC_KEY=')#" .env
    sed -i "s#^VAPID_PRIVATE_KEY=.*#$(echo "$KEYS" | grep '^VAPID_PRIVATE_KEY=')#" .env
fi
deploy/permissions.sh

echo "==> Database"
as_app php artisan migrate --force
as_app php artisan db:seed --force
as_app php artisan optimize

echo "==> PHP-FPM-pool"
install -m 0644 deploy/php-fpm/padelteam.conf "/etc/php/$PHP_VER/fpm/pool.d/padelteam.conf"
systemctl restart "php$PHP_VER-fpm"

echo "==> Apache"
a2enmod ssl rewrite headers proxy_fcgi setenvif expires >/dev/null
sed "s/padel.example.nl/$DOMAIN/g" deploy/apache/padelteam.conf > /etc/apache2/sites-available/padelteam.conf
a2ensite padelteam >/dev/null
mkdir -p public/.well-known/acme-challenge
deploy/permissions.sh
apache2ctl configtest
systemctl reload apache2

if [ "${SKIP_CERTBOT:-0}" != "1" ] && [ ! -d "/etc/letsencrypt/live/$DOMAIN" ]; then
    echo "==> HTTPS-certificaat (Let's Encrypt)"
    certbot certonly --webroot -w "$APP_DIR/public" -d "$DOMAIN" -m "$ADMIN_EMAIL" \
        --agree-tos --non-interactive --deploy-hook "systemctl reload apache2"
fi
if [ -d "/etc/letsencrypt/live/$DOMAIN" ]; then
    sed "s/padel.example.nl/$DOMAIN/g" deploy/apache/padelteam-ssl.conf > /etc/apache2/sites-available/padelteam-ssl.conf
    a2ensite padelteam-ssl >/dev/null
    apache2ctl configtest
    systemctl restart apache2
else
    echo "LET OP: geen certificaat gevonden voor $DOMAIN; de https-site is nog niet geactiveerd."
fi

echo "==> Geplande taken en back-upmap"
install -m 0644 deploy/cron/padelteam /etc/cron.d/padelteam
install -d -m 0700 /var/backups/padelteam

cat <<EOF

Klaar. Nog te doen:
  1. Vul de SMTP-gegevens in:   nano $APP_DIR/.env   (regels MAIL_...)
     en laad de configuratie:   runuser -u $APP_USER -- php artisan optimize && systemctl reload php$PHP_VER-fpm
  2. Maak de eerste aanvoerder: runuser -u $APP_USER -- php $APP_DIR/artisan padel:create-captain
  3. Open https://$DOMAIN en log in.
EOF
[ "${NEW_ENV:-0}" = "1" ] && echo "  (.env is nieuw aangemaakt vanuit .env.example)"
exit 0
