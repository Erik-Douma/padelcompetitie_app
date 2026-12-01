{{-- Logo als het bestand bestaat, anders een vervangbare tekstweergave. --}}
@php($logo = config('padel.logo'))
@if ($logo && is_file(public_path($logo)))
    <img src="/{{ $logo }}" alt="{{ config('padel.club_name') }}" class="brand__logo">
@else
    <span class="brand__mark" aria-hidden="true">VB</span>
@endif
