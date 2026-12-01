# Installatie- en beheerhandleiding

**Padelteam De Vliegende Bal** – webapp voor planning, beschikbaarheid, selectie, rijden en hapjes.

Deze handleiding gaat uit van een Debian 13-server ("trixie") met Apache2, een eigen domeinnaam en toegang als root (`sudo`). Overal waar `<...>` staat vul je je eigen gegevens in.

---

## 1. Overzicht van de inrichting

| Onderdeel | Keuze |
| --- | --- |
| Taal/framework | PHP 8.4 (standaard in Debian 13) met Laravel 13 |
| Webserver | Apache2 met PHP-FPM (eigen pool, eigen systeemgebruiker `padelteam`) |
| Database | SQLite-bestand in `storage/database/padel.sqlite` |
| E-mail | SMTP |
| Pushmeldingen | Standaard Web Push met VAPID (`minishlink/web-push`) |
| Herinneringen | Cron → `php artisan schedule:run` (elke minuut) |
| Frontend | Blade-sjablonen, één CSS- en één JS-bestand in `public/`. Er is **geen** buildstap en geen Node.js nodig. |

Mappen:

```
/var/www/padelteam/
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

- Code is van `root`, groep `padelteam`, alleen-lezen voor de app.
- Alleen `storage/` en `bootstrap/cache/` zijn schrijfbaar voor de app.
- Apache (`www-data`) mag alleen de map `public/` lezen (via ACL). `.env`, database en foto's zijn voor Apache onbereikbaar.

---

## 2. Vooraf regelen

1. **Domeinnaam**: maak een DNS-record (A en/of AAAA) aan, bijvoorbeeld `padel.<jouwdomein.nl>`, dat naar de server wijst.
2. **Poorten**: 80 en 443 open in de firewall (80 is nodig voor het aanvragen en vernieuwen van het certificaat).
3. **SMTP-account**: hostnaam, poort, gebruikersnaam, wachtwoord en afzenderadres van je mailprovider (bijv. het mailpakket van je domein). Zorg dat SPF/DKIM voor het afzenderdomein in orde zijn, anders belandt mail in de spam.
4. **Git**: de code staat in een Git-repository die de server kan clonen.

Controleer de PHP-versie die Debian levert:

```bash
apt-cache policy php8.4-fpm   # verwacht 8.4.x (minimaal 8.4.1)
```

---

## 3. Installatie

```bash
sudo apt-get update && sudo apt-get install -y git
sudo git clone <URL-van-de-repository> /var/www/padelteam
cd /var/www/padelteam
sudo deploy/install.sh padel.<jouwdomein.nl> <beheerder@jouwdomein.nl>
```

Het script (veilig om opnieuw te draaien):

1. installeert Apache2, PHP 8.4-FPM met de extensies `sqlite3 mbstring xml curl gd gmp intl bcmath zip`, Composer, `sqlite3`, `acl` en `certbot`;
2. maakt de systeemgebruiker `padelteam` (zonder login);
3. installeert de PHP-pakketten zonder ontwikkelpakketten (`composer install --no-dev`);
4. maakt `.env` aan uit `.env.example`, genereert `APP_KEY` en een VAPID-sleutelpaar (een bestaande `.env` blijft ongemoeid);
5. maakt de database, zet de huidige competitie klaar (*AA Drink winter Padel 2026/2027*, team *DE VLIEGENDE BAL 3*, MijnKNLTB competitie-ID en team-ID 802) en bouwt de productiecaches;
6. installeert de PHP-FPM-pool (`/etc/php/8.4/fpm/pool.d/padelteam.conf`);
7. zet de Apache-site op poort 80 aan, vraagt een Let's Encrypt-certificaat aan en zet daarna de https-site aan;
8. installeert de geplande taken (`/etc/cron.d/padelteam`) en de back-upmap.

Wil je zelf voor een certificaat zorgen (of draait de server achter een andere proxy), start dan met `SKIP_CERTBOT=1 sudo -E deploy/install.sh ...` en pas de paden in `/etc/apache2/sites-available/padelteam-ssl.conf` aan.

### 3.1 E-mail (SMTP) instellen

```bash
sudo nano /var/www/padelteam/.env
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
cd /var/www/padelteam
sudo runuser -u padelteam -- php artisan optimize
sudo systemctl reload php8.4-fpm
```

### 3.2 Pushmeldingen (VAPID)

Het installatiescript heeft al een sleutelpaar in `.env` gezet (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`). Controleer nog `VAPID_SUBJECT` (een `mailto:`-adres waarop pushdiensten je kunnen bereiken).

- De **private key is geheim**; hij staat alleen in `.env`.
- **Vervang de sleutels niet** zonder reden: alle leden moeten daarna push opnieuw inschakelen. Handmatig een nieuw paar maken: `sudo php artisan padel:vapid`.
- Push werkt alleen via **https** (op `localhost` na).

### 3.3 Eerste aanvoerder

Er bestaat geen standaardaccount of -wachtwoord. Maak de eerste aanvoerder zo aan:

```bash
cd /var/www/padelteam
sudo runuser -u padelteam -- php artisan padel:create-captain
```

Je vult naam, e-mailadres en (twee keer, onzichtbaar) een wachtwoord van minimaal 10 tekens in. Liever geen wachtwoord in de terminal? Gebruik `--link`: het script toont dan een eenmalige link (72 uur geldig) en mailt die ook.

Het commando weigert als er al een actieve aanvoerder is. Overdragen gaat daarna in de app via **Beheer → Teamleden → (jezelf) → Aanvoerderschap overdragen**.

### 3.4 Controle na installatie

```bash
curl -I https://padel.<jouwdomein.nl>/inloggen          # 200, met Strict-Transport-Security
curl -I https://padel.<jouwdomein.nl>/.env              # 403 of 404, nooit de inhoud
curl -I https://padel.<jouwdomein.nl>/manifest.webmanifest   # 200
sudo runuser -u padelteam -- php /var/www/padelteam/artisan schedule:list
sudo runuser -u padelteam -- php /var/www/padelteam/artisan padel:notify   # handmatige run
```

Log in, ga naar **Mijn profiel** en tik op **Pushmeldingen inschakelen** en daarna **Testmelding sturen**.

---

## 4. Eerste gebruik

1. **Beheer → Teamleden → + Lid uitnodigen**: vul naam, e-mail en telefoon in. Het lid krijgt een mail met een eenmalige link (72 uur geldig) en stelt zelf een wachtwoord in. Verlopen? Kies *Uitnodiging opnieuw sturen*.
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
  cd /var/www/padelteam
  sudo php artisan padel:icons
  sudo deploy/permissions.sh
  ```

  Wijzig daarna in `public/sw.js` de regel `const VERSION = 'v1';` (bijv. naar `'v2'`) zodat telefoons de nieuwe bestanden ophalen. Op een iPhone verschijnt een nieuw icoon pas nadat de app opnieuw op het beginscherm is gezet.

---

## 6. Back-up en herstel

**Wat wordt bewaard**: de SQLite-database (via `sqlite3 .backup`, veilig terwijl de app draait), de profielfoto's en `.env`.

- Automatisch: elke nacht om 03:30 (`/etc/cron.d/padelteam`), 30 dagen bewaard in `/var/backups/padelteam/` (alleen leesbaar voor root). Log: `/var/log/padelteam-backup.log`.
- Handmatig: `sudo /var/www/padelteam/deploy/backup.sh`
- **Kopieer de back-ups ook naar een andere plek** (bijv. versleuteld met `restic`, `borg` of `gpg`). Let op: het archief bevat `.env` met de geheime sleutels.

Herstellen:

```bash
ls /var/backups/padelteam/
sudo /var/www/padelteam/deploy/restore.sh /var/backups/padelteam/padelteam-<datum>.tar.gz
```

Het script zet de app in onderhoudsmodus, bewaart de huidige database als `padel.sqlite.voor-herstel-<tijd>`, zet database en foto's terug en draait migraties. Op een **nieuwe server**: eerst gewoon installeren (hoofdstuk 3), daarna herstellen met `--met-env` zodat ook de oorspronkelijke sleutels (inclusief VAPID) terugkomen.

Test het herstel af en toe op een testserver.

---

## 7. Updates

**App bijwerken** (maakt eerst een back-up, zet de site kort in onderhoud):

```bash
sudo /var/www/padelteam/deploy/update.sh
```

**Systeem**: houd Debian bij met `sudo apt update && sudo apt upgrade` (of `unattended-upgrades`). Na een PHP-update: `sudo systemctl restart php8.4-fpm`.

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
| Lege pagina of 500-fout | `sudo tail -n 50 /var/www/padelteam/storage/logs/laravel-*.log` en `/var/log/apache2/padelteam-error.log` |
| `attempt to write a readonly database` | Rechten op `storage/database/`: `sudo deploy/permissions.sh` |
| 403 op CSS/JS/iconen | ACL ontbreekt: `sudo deploy/permissions.sh`, controleer `getfacl /var/www/padelteam/public` |
| Wijziging in `.env` werkt niet | `runuser -u padelteam -- php artisan optimize` en `systemctl reload php8.4-fpm` |
| Mails komen niet aan | **Beheer → Meldingen** toont de foutmelding. Controleer SMTP-gegevens, poort/scheme en SPF/DKIM. |
| Geen herinneringen | `cat /etc/cron.d/padelteam`, `php artisan schedule:list`, en `php artisan padel:notify` handmatig draaien |
| Push "op de server nog niet ingesteld" | `VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY` ontbreken in `.env` |
| Push werkt niet op iPhone | App niet vanaf het beginscherm geopend, iOS ouder dan 16.4, of meldingen uitgezet in Instellingen |
| Te veel inlogpogingen | Na 5 foute pogingen per minuut volgt een korte blokkade; even wachten |
