{{ $title }}
{{ $subtitle }}

Hoi {{ $user->firstName() }},

@foreach ($lines as $line)
- {{ $line }}
@endforeach

Open de wedstrijd: {{ $url }}

--
{{ config('padel.app_name') }}
Je meldingsvoorkeur pas je aan bij Mijn profiel.
