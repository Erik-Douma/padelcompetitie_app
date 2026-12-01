#!/usr/bin/env bash
# Kopie van het generieke proxy-https.sh van deze VPS (zelfde script als voor
# huttentocht/streepjeslijst), meegeleverd zodat deploy/install.sh het kan aanroepen.
#
#
# proxy-https.sh — Zet een bestaande backend-site (die lokaal op een poort draait)
# achter een nette, name-based reverse proxy op :80 en regelt HTTPS via Certbot.
#
# Herbruikbaar voor elk domein op deze VPS. Raakt ANDERE sites niet:
#   - matcht alleen het opgegeven ServerName/ServerAlias;
#   - bestandsnaam 'zz-...' laadt NA bestaande sites, dus de huidige default
#     op :80 blijft default;
#   - bewerkt geen enkele andere vhost en zet niets uit.
#
# Veilig om opnieuw te draaien voor een site die al HTTPS heeft: de redirect naar
# https blijft staan en de bestaande -le-ssl.conf krijgt (eenmalig) de
# X-Forwarded-Proto-header erbij.
#
# De backend krijgt van de proxy:
#   Host               het echte domein (ProxyPreserveHost On)
#   X-Forwarded-For    het IP-adres van de bezoeker (mod_proxy, automatisch)
#   X-Forwarded-Proto  http of https, zoals de bezoeker binnenkwam
# Flask: app.wsgi_app = ProxyFix(app.wsgi_app, x_for=1, x_proto=1, x_host=1)
#
# Gebruik:
#   sudo EMAIL=jij@example.nl bash proxy-https.sh <hoofddomein> <backend_poort> [extra_domein ...]
#
# Voorbeeld (www + kaal domein naar de site op poort 8001):
#   sudo EMAIL=jij@example.nl bash proxy-https.sh www.erikdouma.nl 8001 erikdouma.nl
#
# Env:
#   EMAIL         Let's Encrypt contact (verplicht als ENABLE_HTTPS=true)
#   ENABLE_HTTPS  'true' (default) = certbot proberen; 'false' = alleen http-proxy
#
set -euo pipefail

c_info() { printf '\033[1;34m[i]\033[0m %s\n' "$*"; }
c_ok()   { printf '\033[1;32m[ok]\033[0m %s\n' "$*"; }
c_warn() { printf '\033[1;33m[!]\033[0m %s\n' "$*"; }
c_err()  { printf '\033[1;31m[x]\033[0m %s\n' "$*" >&2; }
die()    { c_err "$*"; exit 1; }

PRIMARY="${1:-}"
BACKEND_PORT="${2:-}"
[ -n "$PRIMARY" ] && [ -n "$BACKEND_PORT" ] || \
  die "Gebruik: sudo bash proxy-https.sh <hoofddomein> <backend_poort> [extra_domein ...]"
shift 2
ALIASES=("$@")
[[ "$BACKEND_PORT" =~ ^[0-9]+$ ]] || die "Backendpoort moet een getal zijn: $BACKEND_PORT"

EMAIL="${EMAIL:-}"
ENABLE_HTTPS="${ENABLE_HTTPS:-true}"

[ "$(id -u)" -eq 0 ] || die "Draai als root: sudo bash proxy-https.sh ..."
[ "$ENABLE_HTTPS" != "true" ] || [ -n "$EMAIL" ] || die "Geef een contactadres mee: sudo EMAIL=jij@example.nl bash proxy-https.sh ..."
command -v apache2ctl >/dev/null || die "Apache2 niet gevonden."

SAFE="$(printf '%s' "$PRIMARY" | tr '.' '-')"
SITE="zz-${SAFE}-proxy"
CONF="/etc/apache2/sites-available/${SITE}.conf"
SSL_CONF="/etc/apache2/sites-available/${SITE}-le-ssl.conf"
SERVER_IP="$(hostname -I 2>/dev/null | awk '{print $1}')"
NEED_RESTART=0

ALL_DOMAINS=("$PRIMARY")
[ "${#ALIASES[@]}" -gt 0 ] && ALL_DOMAINS+=("${ALIASES[@]}")

c_info "Domein(en): ${ALL_DOMAINS[*]}"
c_info "Backend:    127.0.0.1:${BACKEND_PORT}"
c_info "Server-IP:  ${SERVER_IP:-onbekend}   HTTPS: ${ENABLE_HTTPS}"

# --------------------------------------------------------------------------- #
# 1. mod_proxy en mod_headers aan
# --------------------------------------------------------------------------- #
for m in proxy proxy_http headers; do
  if ! a2query -m "$m" >/dev/null 2>&1; then
    a2enmod "$m" >/dev/null
    NEED_RESTART=1
    c_ok "mod_$m ingeschakeld."
  fi
done

# --------------------------------------------------------------------------- #
# 2. Reverse-proxy-vhost op :80 schrijven
# --------------------------------------------------------------------------- #
ALIAS_LINE=""
[ "${#ALIASES[@]}" -gt 0 ] && ALIAS_LINE="    ServerAlias ${ALIASES[*]}"

BACKUP=""
if [ -f "$CONF" ]; then
  BACKUP="$(mktemp)"
  cp -p "$CONF" "$BACKUP"
fi

c_info "Vhost schrijven: $CONF"
{
  echo "# Beheerd door proxy-https.sh — reverse proxy voor ${PRIMARY} -> 127.0.0.1:${BACKEND_PORT}"
  echo "<VirtualHost *:80>"
  echo "    ServerName ${PRIMARY}"
  [ -n "$ALIAS_LINE" ] && echo "$ALIAS_LINE"
  echo "    ProxyPreserveHost On"
  # Certbot kopieert deze regel naar de :443-host; daar wordt het dan vanzelf 'https'.
  echo "    RequestHeader set X-Forwarded-Proto \"expr=%{REQUEST_SCHEME}\""
  echo "    ProxyPass        / http://127.0.0.1:${BACKEND_PORT}/"
  echo "    ProxyPassReverse / http://127.0.0.1:${BACKEND_PORT}/"
  echo "    ErrorLog  \${APACHE_LOG_DIR}/${SITE}_error.log"
  echo "    CustomLog \${APACHE_LOG_DIR}/${SITE}_access.log combined"
  # Al HTTPS (eerdere run)? Dan de redirect behouden die certbot hier neerzette.
  if [ -f "$SSL_CONF" ]; then
    echo "RewriteEngine on"
    n="${#ALL_DOMAINS[@]}"
    for i in "${!ALL_DOMAINS[@]}"; do
      if [ "$i" -lt $((n - 1)) ]; then
        echo "RewriteCond %{SERVER_NAME} =${ALL_DOMAINS[$i]} [OR]"
      else
        echo "RewriteCond %{SERVER_NAME} =${ALL_DOMAINS[$i]}"
      fi
    done
    echo "RewriteRule ^ https://%{SERVER_NAME}%{REQUEST_URI} [END,NE,R=permanent]"
  fi
  echo "</VirtualHost>"
} > "$CONF"

# Bestaande HTTPS-host (van certbot) ook de X-Forwarded-Proto-header geven.
SSL_BACKUP=""
if [ -f "$SSL_CONF" ] && ! grep -q "X-Forwarded-Proto" "$SSL_CONF"; then
  SSL_BACKUP="$(mktemp)"
  cp -p "$SSL_CONF" "$SSL_BACKUP"
  sed -i '/^[[:space:]]*ProxyPreserveHost[[:space:]]/a\    RequestHeader set X-Forwarded-Proto "https"' "$SSL_CONF"
  c_ok "X-Forwarded-Proto toegevoegd aan $SSL_CONF"
fi

a2ensite "${SITE}.conf" >/dev/null
if ! apache2ctl configtest; then
  [ -n "$BACKUP" ] && cp -p "$BACKUP" "$CONF"
  [ -n "$SSL_BACKUP" ] && cp -p "$SSL_BACKUP" "$SSL_CONF"
  die "configtest faalde; vorige versie teruggezet, Apache NIET herladen."
fi
rm -f "$BACKUP" "$SSL_BACKUP"
if [ "$NEED_RESTART" -eq 1 ]; then systemctl restart apache2; else systemctl reload apache2; fi
c_ok "HTTP-proxy actief op :80."

# --------------------------------------------------------------------------- #
# 3. HTTPS via Certbot (alleen als alle domeinen al naar deze VPS wijzen)
# --------------------------------------------------------------------------- #
if [ "$ENABLE_HTTPS" = "true" ]; then
  # Waarschuw als een ANDERE vhost hetzelfde ServerName heeft: dan kan Certbot
  # de verkeerde vhost kiezen (gaf eerder 'duplicate WSGI daemon definition').
  esc="$(printf '%s' "$PRIMARY" | sed 's/\./\\./g')"
  dup="$(grep -rlE "^[[:space:]]*ServerName[[:space:]]+${esc}([[:space:]]|$)" \
         /etc/apache2/sites-enabled/ 2>/dev/null | grep -vE "/${SITE}(-le-ssl)?\.conf$" || true)"
  if [ -n "$dup" ]; then
    c_warn "ServerName ${PRIMARY} staat óók in: ${dup}"
    c_warn "Geef die (backend-)vhost een interne ServerName, anders kan Certbot"
    c_warn "de verkeerde vhost kiezen. HTTPS wordt nu overgeslagen."
    exit 1
  fi
  dns_ok=1
  for d in "${ALL_DOMAINS[@]}"; do
    r="$(getent hosts "$d" 2>/dev/null | awk '{print $1; exit}')"
    if [ "$r" = "$SERVER_IP" ]; then
      c_ok "DNS ok: $d -> $SERVER_IP"
    else
      c_warn "DNS: $d wijst naar ${r:-niets}, niet naar $SERVER_IP"
      dns_ok=0
    fi
  done

  if [ "$dns_ok" -eq 1 ]; then
    command -v certbot >/dev/null || { apt-get update -qq; apt-get install -y -qq certbot python3-certbot-apache >/dev/null; }
    cb_args=()
    for d in "${ALL_DOMAINS[@]}"; do cb_args+=(-d "$d"); done
    certbot --apache "${cb_args[@]}" --non-interactive --agree-tos -m "$EMAIL" --redirect
    c_ok "HTTPS actief voor: ${ALL_DOMAINS[*]}"
  else
    c_warn "HTTPS overgeslagen tot de DNS klopt. De http-proxy werkt al."
    echo
    echo "Zet bij OVH per domein een A-record naar deze VPS en verwijder de OVH-redirect (TXT):"
    for d in "${ALL_DOMAINS[@]}"; do
      echo "   ${d}  ->  A ${SERVER_IP}   (verwijder TXT \"1|...\" / \"2|...\" voor dit record)"
    done
    echo
    echo "Belangrijk: wijzig ALLEEN het A-record. Laat MX- en SPF-records (mail) staan."
    echo "Draai dit script daarna opnieuw om HTTPS te zetten."
  fi
fi

echo
c_ok "Klaar voor ${PRIMARY}."
