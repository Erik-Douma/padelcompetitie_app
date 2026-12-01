@props(['heading', 'footer' => null])
@php($c = config('padel.colors'))
<!DOCTYPE html>
<html lang="nl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $heading }}</title></head>
<body style="margin:0;padding:0;background:{{ $c['muted'] }};font-family:Arial,Helvetica,sans-serif;color:{{ $c['text'] }};">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $c['muted'] }};padding:24px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden;">
            <tr><td style="background:{{ $c['primary'] }};color:#ffffff;padding:16px 20px;border-bottom:4px solid {{ $c['accent'] }};font-weight:bold;font-size:16px;">
                {{ config('padel.app_name') }}
            </td></tr>
            <tr><td style="padding:20px;font-size:16px;line-height:1.5;">
                <h1 style="font-size:20px;margin:0 0 8px;">{{ $heading }}</h1>
                {{ $slot }}
            </td></tr>
            <tr><td style="padding:12px 20px 20px;font-size:12px;color:#5b6780;">
                {{ $footer ?? 'Je ontvangt dit bericht als lid van het padelteam. Je meldingsvoorkeur pas je aan bij Mijn profiel.' }}
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
