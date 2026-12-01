# Padelteam De Vliegende Bal

Mobiele webapp (PWA) voor het padelteam van tennis- en padelvereniging De Vliegende Bal: wanneer en waar spelen we, wie is beschikbaar, welke vier spelers zijn geselecteerd, wie rijdt, wie regelt de hapjes en waar verzamelen we.

- **Installatie en beheer**: zie [docs/INSTALLATIE.md](docs/INSTALLATIE.md).
- **Techniek**: PHP 8.4+ (getest op 8.4 en 8.5), Laravel 13, Blade, SQLite, SMTP, Web Push (VAPID), cron. Geen Node.js of buildstap nodig.

## Structuur

| Pad | Inhoud |
| --- | --- |
| `app/Services/` | Bedrijfsregels: beschikbaarheid, selectie (max. 4), taken, afmeldingen, wedstrijden, competities, leden, herinneringen en verzending |
| `app/Support/FixtureOverview.php` | Wat er per wedstrijd nog geregeld moet worden (“Nog 2 reacties nodig”, “Chauffeur gezocht”, …) |
| `database/migrations/` | Datamodel, inclusief triggers en unieke indexen die de regels ook in de database afdwingen |
| `database/seeders/DemoSeeder.php` | Afzonderlijk laadbare, herkenbaar fictieve demonstratiegegevens |
| `resources/views/` | Blade-schermen (Start, Wedstrijden, Team, Mijn profiel, Beheer) en e-mails |
| `public/` | `css/app.css`, `js/app.js`, `sw.js` (service worker), `offline.html`, iconen |
| `config/padel.php` | Appnaam, huisstijlkleuren, herinneringsstandaarden, VAPID |
| `deploy/` | Apache-vhosts, PHP-FPM-pool, cron, en scripts voor installatie, rechten, updates, back-up en herstel |
| `tests/Feature/` | Geautomatiseerde tests van de belangrijkste scenario's |

## Snel starten (ontwikkeling)

```bash
composer install
cp .env.example .env   # pas aan voor lokaal gebruik, zie docs/INSTALLATIE.md §9
php artisan key:generate
php artisan migrate --seed
php artisan db:seed --class=DemoSeeder
php artisan serve
php artisan test
```

## Artisan-commando's

| Commando | Doel |
| --- | --- |
| `padel:create-captain` | Eerste aanvoerder aanmaken (geen standaardwachtwoord) |
| `padel:notify` | Herinneringen inplannen en meldingen versturen (via scheduler, elke minuut) |
| `padel:vapid` | VAPID-sleutelpaar genereren |
| `padel:icons` | App-iconen maken uit `public/img/logo.png` (of vervangend beeldmerk) |
| `padel:prune` | Oude links en meldingen opruimen (dagelijks) |
