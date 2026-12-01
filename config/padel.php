<?php

return [

    /*
    | Vaste app-identiteit. De naam verandert niet per competitie; de actieve
    | competitie en teamnaam worden daarnaast getoond.
    */
    'app_name' => env('PADEL_APP_NAME', 'Padelteam De Vliegende Bal'),
    'short_name' => env('PADEL_SHORT_NAME', 'Vliegende Bal'),
    'club_name' => env('PADEL_CLUB_NAME', 'De Vliegende Bal'),

    /*
    | Logo (relatief aan public/). Ontbreekt het bestand, dan toont de app een
    | tekstweergave. Na plaatsen van een logo: `php artisan padel:icons`.
    */
    'logo' => env('PADEL_LOGO', 'img/logo.png'),

    /*
    | Huisstijlkleuren. Dit is de enige plek waar ze staan: /theme.css, het
    | webmanifest en de e-mails lezen ze hier uit. Stem af op het logo.
    */
    'colors' => [
        'primary' => env('PADEL_COLOR_PRIMARY', '#0b2a5b'),       // donkerblauw
        'primary_dark' => env('PADEL_COLOR_PRIMARY_DARK', '#071c3d'),
        'accent' => env('PADEL_COLOR_ACCENT', '#ffd21f'),         // geel
        'accent_dark' => env('PADEL_COLOR_ACCENT_DARK', '#e6b800'),
        'surface' => env('PADEL_COLOR_SURFACE', '#ffffff'),
        'muted' => env('PADEL_COLOR_MUTED', '#eef1f6'),           // lichtgrijs
        'text' => env('PADEL_COLOR_TEXT', '#14213d'),
        'ok' => env('PADEL_COLOR_OK', '#1f7a3f'),
        'warn' => env('PADEL_COLOR_WARN', '#a15c00'),
        'danger' => env('PADEL_COLOR_DANGER', '#b3261e'),
    ],

    // Aantal spelers per wedstrijd (padelcompetitie: 2 dubbels = 4 spelers).
    'team_size' => 4,

    'reminders' => [
        // Standaardwaarden; de aanvoerder past ze aan onder Beheer > Instellingen.
        'default_days_before' => [7, 2],
        'default_send_time' => '19:00',
        // Een herinnering die door storing of late invoer meer dan zoveel uur
        // te laat zou komen, wordt overgeslagen.
        'catch_up_hours' => 24,
    ],

    'notifications' => [
        // Wijzigingsmeldingen wachten even, zodat meerdere aanpassingen aan
        // dezelfde wedstrijd in één bericht worden gebundeld.
        'bundle_delay_minutes' => (int) env('PADEL_BUNDLE_DELAY_MINUTES', 3),
        'max_attempts' => 5,
    ],

    'tokens' => [
        'invite_hours' => 72,
        'reset_minutes' => 60,
    ],

    'vapid' => [
        'subject' => env('VAPID_SUBJECT', 'mailto:aanvoerder@example.org'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
    ],

    // Zet op false om tijdens demo/test nooit echte e-mail of push te versturen.
    'send_enabled' => (bool) env('PADEL_SEND_ENABLED', true),
];
