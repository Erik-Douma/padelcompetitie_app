@php($c = config('padel.colors'))
<x-mail-layout :heading="$title">
    <p style="margin:0 0 12px;color:#5b6780;">{{ $subtitle }}</p>
    <p style="margin:0 0 12px;">Hoi {{ $user->firstName() }},</p>
    <ul style="padding-left:20px;margin:0 0 16px;">
        @foreach ($lines as $line)
            <li style="margin-bottom:6px;">{{ $line }}</li>
        @endforeach
    </ul>
    <p style="margin:20px 0;">
        <a href="{{ $url }}" style="display:inline-block;background:{{ $c['accent'] }};color:{{ $c['primary_dark'] }};padding:12px 20px;border-radius:10px;font-weight:bold;text-decoration:none;">Open de wedstrijd</a>
    </p>
</x-mail-layout>
