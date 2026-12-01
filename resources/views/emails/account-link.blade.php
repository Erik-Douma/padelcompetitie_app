@php($c = config('padel.colors'))
<x-mail-layout :heading="$subjectLine" footer="Dit is een noodzakelijke accountmail. Je ontvangt hem altijd per e-mail.">
    <p style="margin:0 0 12px;">Hoi {{ $user->firstName() }},</p>
    <p style="margin:0 0 12px;">{{ $intro }}</p>
    <p style="margin:20px 0;">
        <a href="{{ $url }}" style="display:inline-block;background:{{ $c['accent'] }};color:{{ $c['primary_dark'] }};padding:12px 20px;border-radius:10px;font-weight:bold;text-decoration:none;">{{ $buttonLabel }}</a>
    </p>
    <p style="margin:0 0 12px;font-size:14px;color:#5b6780;">{{ $validity }}</p>
    <p style="margin:0;font-size:13px;color:#5b6780;word-break:break-all;">Werkt de knop niet? Kopieer deze link: {{ $url }}</p>
</x-mail-layout>
