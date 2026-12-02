# Installatie- en beheerhandleiding

**Padelteam De Vliegende Bal** – webapp voor planning, beschikbaarheid, selectie, rijden en hapjes.

Deze handleiding is afgestemd op de VPS waar ook de andere sites (o.a. huttentocht, streepjeslijst, verduurzaming) draaien: Debian (op deze VPS de testing-tak, `cat /etc/debian_version` geeft `forky/sid`) met Apache2, toegang als root (`sudo`). De app komt in `/var/www/padelcompetitie` en is bereikbaar via **https://padelcompetitie.erikdouma.nl**. Overal waar `<...>` staat vul je je eigen gegevens in.

---

## 1. Overzicht van de inrichting

| Onderdeel | Keuze |
| --- | --- |
| Taal/framework | PHP 8.4 of nieuwer (automatisch dezelfde versie als de `php` van de server; getest op 8.4 en 8.5) met Laravel 13 |
| Webserver | Apache2 met PHP-FPM (eigen pool `padelcompetitie`, eigen systeemgebruiker `padelcompetitie`) |
| Bereikbaarheid | Backend-vhost op poort **8007**, alleen via 127.0.0.1. Een proxy-vhost `zz-padelcompetitie-erikdouma-nl-proxy` op 80/443 doet https (Let's Encrypt) en stuurt door naar 8007 |
| Database | SQLite-bestand in `storage/database/padel.sqlite` |
| E-mail | SMTP |
| Pushmeldingen | Standaard Web Push met VAPID (`minishlink/web-push`) |
| Herinneringen | Cron → `php artisan schedule:run` (elke minuut) |
| Frontend | Blade-sjablonen, één CSS- en één JS-bestand in `public/`. Er is **geen** buildstap en geen Node.js nodig. |

Verkeer:

```
browser ──https──▶ Apache :443  zz-padelcompetitie-erikdouma-nl-proxy-le-ssl.conf  (certbot)
                         │  ProxyPass, Host + X-Forwarded-For/-Proto
                         ▼
                  Apache 127.0.0.1:8007  padelcompetitie.conf  (ServerName padelcompetitie.local)
                         │  alleen index.php, via eigen socket
                         ▼
                  PHP-FPM-pool padelcompetitie  ──▶  /var/www/padelcompetitie
```

De backend-vhost heeft bewust een interne ServerName, zodat `certbot --apache` nooit die vhost kiest. Hij weigert alles wat niet van 127.0.0.1/::1 komt, ook als poort 8007 van buitenaf open zou staan. Via `SetEnv HTTPS on` en `mod_remoteip` ziet de app dat de bezoeker https gebruikt, en kent hij het echte IP-adres (nodig voor de bescherming tegen te veel inlogpogingen).

Mappen:

```
/var/www/padelcompetitie/
├── public/            ← het ENIGE wat Apache aanbiedt (CSS, JS, iconen, index.php, sw.js)
├── app/, config/, resources/, routes/, vendor/  ← code (alleen-lezen voor de app)
├── storage/
│   ├── database/padel.sqlite   ← alle gegevens
│   ├── app/private/avatars/    ← profielfoto's (alleen via inloggen bereikbaar)
│   └── logs/                   ← logbestanden
├── .env               ← configuratie en geheime sleutels (niet in Git, niet via web)
└── deploy/            ← Apache-, PHP-FPM-, cron-configuratie en beheerscripts
```

Rechten (gezet door `deploy/permissions.sh`):

- Code is van `root`, groep `padelcompetitie`, alleen-lezen voor de app.
- Alleen `storage/` en `bootstrap/cache/` zijn schrijfbaar voor de app.
- Apache (`www-data`) mag alleen de map `public/` lezen (via ACL). `.env`, database en foto's zijn voor Apache onbereikbaar.

Wat het installatiescript bewust **niet** doet, omdat er meer sites op de server draaien:

- `ports.conf` bewerken. Staat `Listen 8007` daar al, dan blijft alles zoals het is. Anders komt er een eigen `conf-available/padelcompetitie-listen.conf` met `Listen 127.0.0.1:8007`.
- Andere sites, modules of PHP-FPM-pools uitzetten of wijzigen. De standaardsite blijft staan.
- Bestaande pakketten upgraden (`apt-get install --no-upgrade`, alleen wat ontbreekt).
- Apache herstarten als herladen volstaat. Herstarten gebeurt alleen als er een module of `Listen` bij moet, en altijd pas na een geslaagde `apache2ctl configtest`. Faalt de test, dan zet het script de vorige toestand terug.
- De standaard-`php` blind gebruiken: het script stelt één keer de PHP-versie vast en alle commando's, de PHP-FPM-pool en de cron gebruiken daarna expliciet die versie (bijv. `/usr/bin/php8.5`).

---

## 2. Vooraf regelen

1. **DNS**: `padelcompetitie.erikdouma.nl. IN A 54.38.158.92` is aangemaakt. Controleer op de server: `getent hosts padelcompetitie.erikdouma.nl` moet `54.38.158.92` geven. Staat er bij OVH nog een redirect-TXT-record voor deze naam, verwijder dat dan.
2. **Poorten**: 80 en 443 zijn al open voor de andere sites. Poort 8007 hoeft **niet** open in de firewall.
3. **Poort 8007 vrij**: `sudo apache2ctl -S | grep 8007` mag niets tonen (het script controleert dit ook).
4. **SMTP-account**: hostnaam, poort, gebruikersnaam, wachtwoord en afzenderadres van je mailprovider. Zorg dat SPF/DKIM voor het afzenderdomein in orde zijn, anders belandt mail in de spam.
5. **Git**: de server moet de repository kunnen clonen. Is hij privé, gebruik dan een deploy key of token.

Controleer welke PHP de server heeft:

```bash
php -v                        # minimaal 8.4; deze versie wordt ook voor padelcompetitie gebruikt
ls /usr/sbin/php-fpm*         # PHP-FPM-versies die al draaien
```

Wil je bewust een andere versie, geef die dan mee: `sudo PHP_VER=8.5 bash deploy/install.sh ...`.

---

## 3. Installatie

```bash
sudo git clone https://github.com/Erik-Douma/padelcompetitie_app.git /var/www/padelcompetitie
cd /var/www/padelcompetitie
sudo bash deploy/install.sh <beheerder@jouwdomein.nl>
# optioneel: sudo bash deploy/install.sh <e-mail> <domein> <poort>   (standaard padelcompetitie.erikdouma.nl en 8007)
```

Het script (veilig om opnieuw te draaien):

1. bepaalt de PHP-versie (die van de `php` op de server, minimaal 8.4) en controleert of poort 8007 niet al door een andere site wordt gebruikt;
2. installeert alleen wat ontbreekt: PHP-FPM van die versie met de extensies `sqlite3 mbstring xml curl gd gmp intl bcmath zip`, Composer, `sqlite3`, `acl`, `curl` en `cron`;
3. maakt de systeemgebruiker `padelcompetitie` (zonder login);
4. installeert de PHP-pakketten zonder ontwikkelpakketten (`composer install --no-dev`, met die PHP-versie);
5. maakt `.env` aan uit `.env.example` met `APP_URL=https://padelcompetitie.erikdouma.nl`, genereert `APP_KEY` en een VAPID-sleutelpaar (een bestaande `.env` blijft ongemoeid);
6. maakt de database, zet de huidige competitie klaar (*AA Drink winter Padel 2026/2027*, team *DE VLIEGENDE BAL 3*, MijnKNLTB competitie-ID en team-ID 802) en bouwt de productiecaches;
7. installeert de PHP-FPM-pool (`/etc/php/<versie>/fpm/pool.d/padelcompetitie.conf`) en herlaadt PHP-FPM;
8. installeert de backend-vhost `/etc/apache2/sites-available/padelcompetitie.conf` op `*:8007`, test de configuratie en herlaadt Apache. Daarna controleert het met `curl` of de backend antwoordt;
9. installeert de geplande taken (`/etc/cron.d/padelcompetitie`) en de back-upmap;
10. roept `deploy/proxy-https.sh` aan, hetzelfde generieke script als voor de andere sites. Dat maakt de proxy-vhost `zz-padelcompetitie-erikdouma-nl-proxy.conf` op :80, controleert de DNS en vraagt met `certbot --apache --redirect` het certificaat aan.

Lukt stap 10 niet (bijv. omdat de DNS nog niet is doorgekomen), dan werkt de rest gewoon. Draai later alleen nog:

```bash
sudo EMAIL=<beheerder@jouwdomein.nl> bash /var/www/padelcompetitie/deploy/proxy-https.sh padelcompetitie.erikdouma.nl 8007
```

Met `SKIP_PROXY=1` slaat `install.sh` stap 10 helemaal over.

Voor beheer zijn er twee hulpscripts die steeds de juiste PHP-versie en gebruiker kiezen:

- `sudo /var/www/padelcompetitie/deploy/artisan.sh <commando>`: een artisan-commando als de app-gebruiker;
- `sudo /var/www/padelcompetitie/deploy/env-herladen.sh`: een gewijzigde `.env` opnieuw inladen.

### 3.1 E-mail (SMTP) instellen

```bash
sudo nano /var/www/padelcompetitie/.env
```

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp          # smtp = poort 587 met STARTTLS; smtps = poort 465
MAIL_HOST=<smtp.jouwprovider.nl>
MAIL_PORT=587
MAIL_USERNAME=<gebruikersnaam>
MAIL_PASSWORD=<wachtwoord>
MAIL_FROM_ADDRESS="<padel@jouwdomein.nl>"
MAIL_FROM_NAME="Padelteam De Vliegende Bal"
```

Na **elke** wijziging in `.env`:

```bash
sudo /var/www/padelcompetitie/deploy/env-herladen.sh
```

### 3.2 Pushmeldingen (VAPID)

Het installatiescript heeft al een sleutelpaar in `.env` gezet (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`). Controleer nog `VAPID_SUBJECT` (een `mailto:`-adres waarop pushdiensten je kunnen bereiken).

- De **private key is geheim**; hij staat alleen in `.env`.
- **Vervang de sleutels niet** zonder reden: alle leden moeten daarna push opnieuw inschakelen. Handmatig een nieuw paar maken: `sudo /var/www/padelcompetitie/deploy/artisan.sh padel:vapid`.
- Push werkt alleen via **https** (op `localhost` na).

### 3.3 Eerste aanvoerder

Er bestaat geen standaardaccount of -wachtwoord. Maak de eerste aanvoerder zo aan:

```bash
sudo /var/www/padelcompetitie/deploy/artisan.sh padel:create-captain
```

Je vult naam, e-mailadres en (twee keer, onzichtbaar) een wachtwoord van minimaal 10 tekens in. Liever geen wachtwoord in de terminal? Gebruik `--link`: het script toont dan een eenmalige link (72 uur geldig) en mailt die ook.

Het commando weigert als er al een actieve aanvoerder is. Overdragen gaat daarna in de app via **Beheer → Teamleden → (jezelf) → Aanvoerderschap overdragen**.

### 3.4 Controle na installatie

```bash
curl -I https://padelcompetitie.erikdouma.nl/inloggen               # 200, met Strict-Transport-Security
curl -I https://padelcompetitie.erikdouma.nl/.env                   # 403 of 404, nooit de inhoud
curl -I https://padelcompetitie.erikdouma.nl/manifest.webmanifest   # 200
curl -sI -H 'Host: padelcompetitie.erikdouma.nl' http://127.0.0.1:8007/inloggen   # backend direct: 200
curl -m 5 -I http://54.38.158.92:8007/inloggen                      # van buitenaf: geweigerd (403 of geen verbinding)
sudo apache2ctl -S | grep -E '8007|padelcompetitie'
sudo /var/www/padelcompetitie/deploy/artisan.sh schedule:list
sudo /var/www/padelcompetitie/deploy/artisan.sh padel:notify        # handmatige run
```

Log in, ga naar **Mijn profiel** en tik op **Pushmeldingen inschakelen** en daarna **Testmelding sturen**.

---

## 4. Eerste gebruik

1. **Beheer → Teamleden → + Lid uitnodigen**: vul naam, e-mail en telefoon in. Het lid krijgt een mail met een eenmalige link (72 uur geldig) en stelt zelf een wachtwoord in. Verlopen? Kies *Uitnodiging opnieuw sturen*. Verkeerd adres of uitnodiging niet meer nodig? Kies *Intrekken* in het teamoverzicht; zolang iemand zijn account nog niet heeft geactiveerd wordt hij dan volledig verwijderd en werkt de link in de mail niet meer.
2. **Beheer → + Wedstrijd**: tegenstander, datum, aanvang, thuis/uit, vereniging, adres en bij uitwedstrijden vertrektijd en verzamelplek.
3. Leden geven per wedstrijd hun beschikbaarheid door. Op de wedstrijdpagina kiest de aanvoerder bij **Selectie aanpassen** maximaal vier beschikbare spelers.
4. Geselecteerde spelers tikken op **Ik rijd** (uit) of **Ik regel de hapjes** (thuis).

### Afmeldingen

Een geselecteerde speler kan zich niet zelf uit de selectie halen. Via **Afmelding doorgeven** gaat er een verzoek naar de aanvoerder; de wedstrijd toont direct *Afmelding openstaand*. De aanvoerder kiest **Afmelding verwerken** (speler wordt niet beschikbaar, plek en eventuele taak komen vrij) of **Niet doorvoeren**. Hoorde je het buiten de app? Gebruik **Afmelden** naast de speler in de selectie.

### Wedstrijd verplaatsen of afgelasten

- Wijzig je **datum of aanvangstijd**, dan moeten alle beschikbaarheden, de selectie en de taak opnieuw bevestigd worden. Iedereen krijgt bericht, en de wedstrijd toont *Verplaatst – opnieuw bevestigen* tot alles weer rond is.
- **Afgelasten** staat onderaan de wedstrijdpagina (Beheer). Er gaan dan geen herinneringen meer uit. Afgelasting intrekken kan zolang de wedstrijd nog niet begonnen is.

### Nieuwe competitie

**Beheer → Competities → + Nieuwe competitie** met *Direct activeren* aangevinkt. De vorige competitie wordt gearchiveerd: het programma en de toenmalige teamnaam blijven bewaard en zijn te zien via **Wedstrijden → Archief**. De teamleden blijven hetzelfde.

### Vertrekkend lid

**Beheer → Teamleden → (naam) → Lid deactiveren**. Het lid kan niet meer inloggen en verdwijnt uit komende selecties (een eventuele taak komt vrij). Eerdere wedstrijden blijven met zijn naam bewaard. Terughalen kan via *Weer actief maken*.

### Herinneringen

**Beheer → Herinneringen**: standaard 7 en 2 dagen vooraf om 19:00 (Nederlandse tijd, zomer-/wintertijd gaat vanzelf goed).

- Leden die nog niet (opnieuw) hebben gereageerd krijgen een beschikbaarheidsherinnering.
- Is de chauffeur of zijn de hapjes nog niet geregeld, dan krijgen de geselecteerde spelers een taakherinnering.
- Vlak vóór verzending controleert de server opnieuw of het bericht nog klopt; afgelaste, gespeelde of gearchiveerde wedstrijden krijgen niets.
- Meerdere berichten over dezelfde wedstrijd worden gebundeld (standaard 3 minuten wachttijd, `PADEL_BUNDLE_DELAY_MINUTES`).
- Was de server langer dan 24 uur uit, dan wordt een gemiste herinnering overgeslagen in plaats van te laat verstuurd.
- Mislukte verzendingen worden tot 5 keer opnieuw geprobeerd (na 2, 10, 30 en 60 minuten). Bekijk de stand bij **Beheer → Meldingen**.

### Meldingsvoorkeur per lid

Bij **Mijn profiel** kiest ieder lid *Alleen e-mail*, *Alleen pushmeldingen* of *Beide*. Kiest iemand push maar staat push op geen enkel apparaat (meer) aan, dan stuurt de app die berichten toch per e-mail, zodat niemand iets mist. Uitnodigingen en wachtwoordherstel gaan altijd per e-mail.

---

## 5. Huisstijl en logo

- **Kleuren**: alle kleuren staan op één plek, `config/padel.php` (sleutel `colors`), en zijn te overschrijven in `.env` (bijv. `PADEL_COLOR_PRIMARY=#0b2a5b`, `PADEL_COLOR_ACCENT=#ffd21f`). Ze worden gebruikt in de app (`/theme.css`), het webmanifest en de e-mails. Neem de exacte waarden over uit het logo.
- **Logo**: plaats het als `public/img/logo.png` (liefst vierkant of liggend, transparante achtergrond). Zolang het ontbreekt, toont de app een tekstlogo “VB”.
- **App-iconen**: na het plaatsen van het logo opnieuw genereren:

  ```bash
  sudo /var/www/padelcompetitie/deploy/artisan.sh --root padel:icons
  ```

  Wijzig daarna in `public/sw.js` de regel `const VERSION = 'v1';` (bijv. naar `'v2'`) zodat telefoons de nieuwe bestanden ophalen. Op een iPhone verschijnt een nieuw icoon pas nadat de app opnieuw op het beginscherm is gezet.

---

## 6. Back-up en herstel

**Wat wordt bewaard**: de SQLite-database (via `sqlite3 .backup`, veilig terwijl de app draait), de profielfoto's en `.env`.

- Automatisch: elke nacht om 03:30 (`/etc/cron.d/padelcompetitie`), 30 dagen bewaard in `/var/backups/padelcompetitie/` (alleen leesbaar voor root). Log: `/var/log/padelcompetitie-backup.log`.
- Handmatig: `sudo /var/www/padelcompetitie/deploy/backup.sh`
- **Kopieer de back-ups ook naar een andere plek** (bijv. versleuteld met `restic`, `borg` of `gpg`). Let op: het archief bevat `.env` met de geheime sleutels.

Herstellen:

```bash
ls /var/backups/padelcompetitie/
sudo /var/www/padelcompetitie/deploy/restore.sh /var/backups/padelcompetitie/padelcompetitie-<datum>.tar.gz
```

Het script zet de app in onderhoudsmodus, bewaart de huidige database als `padel.sqlite.voor-herstel-<tijd>`, zet database en foto's terug en draait migraties. Op een **nieuwe server**: eerst gewoon installeren (hoofdstuk 3), daarna herstellen met `--met-env` zodat ook de oorspronkelijke sleutels (inclusief VAPID) terugkomen.

Test het herstel af en toe op een testserver.

---

## 7. Updates

**App bijwerken** (maakt eerst een back-up, zet de site kort in onderhoud):

```bash
sudo /var/www/padelcompetitie/deploy/update.sh
```

**Systeem**: houd Debian bij met `sudo apt update && sudo apt upgrade` (of `unattended-upgrades`). Na een PHP-update herstart Debian PHP-FPM zelf; dat geldt voor alle PHP-sites op de server.

**Laravel en pakketten**: werk afhankelijkheden bij op een ontwikkelmachine (`composer update`), draai de tests (`php artisan test`), commit `composer.lock` en voer daarna `update.sh` uit op de server. Houd de [Laravel-ondersteuningstermijnen](https://laravel.com/docs/releases) in de gaten.

**Certificaat**: certbot vernieuwt automatisch (systemd-timer). Controleren: `sudo certbot renew --dry-run`.

---

## 8. Demonstratiegegevens

Alleen voor een **testinstallatie** (bijv. lokaal of een aparte server):

```bash
php artisan migrate:fresh
php artisan db:seed --class=DemoSeeder
```

- Alle tegenstanders beginnen met `[DEMO]`, alle e-mailadressen eindigen op `@demo.invalid`. Naar die adressen verstuurt de app nooit iets, en de gegevens worden direct in de database gezet, dus er ontstaan geen uitnodigingen of meldingen.
- Het script toont één willekeurig wachtwoord voor alle demo-accounts (`aanvoerder@demo.invalid`, `sanne@demo.invalid`, ...).
- Wil je op een testserver helemaal niets versturen, zet dan ook `PADEL_SEND_ENABLED=false` in `.env`.
- Verwijderen: `php artisan migrate:fresh --seed` (wist **alle** gegevens en zet alleen de basiscompetitie terug). Doe dit niet op productie met echte gegevens.

---

## 9. Lokaal ontwikkelen en testen

```bash
composer install
cp .env.example .env        # zet APP_ENV=local, APP_DEBUG=true, APP_URL=http://localhost:8000, MAIL_MAILER=log
php artisan key:generate
php artisan migrate --seed
php artisan db:seed --class=DemoSeeder
php artisan serve           # alleen voor ontwikkeling; productie draait via Apache
php artisan test            # alle tests (SQLite in het geheugen)
```

Push lokaal testen kan op `http://localhost` in Chrome/Edge/Firefox (browsers zien localhost als veilig). Op een telefoon is https nodig.

---

## 10. Pushmeldingen op echte telefoons controleren

De serverkant (VAPID-ondertekening, versleuteling, opruimen van verlopen abonnementen) is automatisch getest. Wat alleen op een echt toestel te controleren is:

**iPhone (iOS/iPadOS 16.4 of nieuwer)**

1. Open de site in Safari, deelknop → **Zet op beginscherm**.
2. Open de app **vanaf het beginscherm** (in Safari zelf werkt Web Push niet), log in.
3. **Mijn profiel → Pushmeldingen inschakelen** → kies *Sta toe* in de iOS-melding.
4. **Testmelding sturen**: de melding moet verschijnen, ook met de app gesloten.
5. Tik op de melding: de app opent op de juiste pagina (bij een wedstrijdmelding de wedstrijd).
6. Controleer bij **Instellingen → Berichtgeving → Vliegende Bal** dat meldingen aan staan.
7. Weiger je de toestemming, dan moet de app uitleggen hoe je het later aanzet en e-mail aanbieden.

**Android (Chrome)**

1. Menu (⋮) → **App installeren**. Open de geïnstalleerde app en log in.
2. **Pushmeldingen inschakelen** → *Toestaan*. **Testmelding sturen**.
3. Sluit de app volledig en laat de aanvoerder iets wijzigen (bijv. jou selecteren): na de bundelwachttijd (±3 min) moet de melding binnenkomen; tikken opent de wedstrijd.

**Algemeen**

- Meerdere apparaten per lid: schakel push op twee toestellen in; beide moeten de testmelding krijgen. Ze staan onder *Apparaten met push* in het profiel.
- Verwijder de app van een toestel en stuur een testmelding: na de eerste mislukte bezorging verdwijnt dat apparaat uit de lijst.
- Offline: zet vliegtuigmodus aan en open de app. Je ziet de offlinepagina; formulieren geven aan dat opslaan pas online kan.

---

## 11. Problemen oplossen

| Symptoom | Oorzaak / oplossing |
| --- | --- |
| Lege pagina of 500-fout | `sudo tail -n 50 /var/www/padelcompetitie/storage/logs/laravel-*.log` en `/var/log/apache2/padelcompetitie-error.log` |
| `attempt to write a readonly database` | Rechten op `storage/database/`: `sudo deploy/permissions.sh` |
| 403 op CSS/JS/iconen | ACL ontbreekt: `sudo deploy/permissions.sh`, controleer `getfacl /var/www/padelcompetitie/public` |
| Wijziging in `.env` werkt niet | `sudo deploy/env-herladen.sh` |
| Mails komen niet aan | **Beheer → Meldingen** toont de foutmelding. Controleer SMTP-gegevens, poort/scheme en SPF/DKIM. |
| Geen herinneringen | `cat /etc/cron.d/padelcompetitie`, `php artisan schedule:list`, en `php artisan padel:notify` handmatig draaien |
| Push "op de server nog niet ingesteld" | `VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY` ontbreken in `.env` |
| Push werkt niet op iPhone | App niet vanaf het beginscherm geopend, iOS ouder dan 16.4, of meldingen uitgezet in Instellingen |
| Te veel inlogpogingen | Na 5 foute pogingen per minuut volgt een korte blokkade; even wachten |
