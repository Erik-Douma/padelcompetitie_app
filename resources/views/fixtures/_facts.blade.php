{{-- Wanneer, waar, vertrek. Verwacht $f (Fixture). --}}
<dl class="facts">
    <dt>Wanneer</dt>
    <dd>{{ ucfirst($f->dateLabel()) }}, {{ $f->timeLabel() }} uur</dd>

    <dt>Waar</dt>
    <dd>
        {{ $f->homeAwayLabel() }}@if ($f->venue_club) · {{ $f->venue_club }}@endif
        @if ($f->venue_location)<br><span class="muted">{{ $f->venue_location }}</span>@endif
    </dd>

    @if ($f->venue_address)
        <dt>Adres</dt>
        <dd>
            {{ $f->venue_address }}
            @if ($f->mapsUrl())<br><a href="{{ $f->mapsUrl() }}" target="_blank" rel="noopener noreferrer">Route openen</a>@endif
        </dd>
    @elseif (! $f->is_home)
        <dt>Adres</dt>
        <dd class="missing">Nog niet bekend</dd>
    @endif

    @if (! $f->is_home)
        <dt>Vertrek</dt>
        <dd class="{{ $f->gather_time ? '' : 'missing' }}">{{ $f->gather_time ? $f->gather_time.' uur' : 'Nog niet bekend' }}</dd>
        <dt>Verzamelen</dt>
        <dd class="{{ $f->gather_place ? '' : 'missing' }}">{{ $f->gather_place ?: 'Nog niet bekend' }}</dd>
    @elseif ($f->gather_time || $f->gather_place)
        <dt>Aanwezig</dt>
        <dd>{{ collect([$f->gather_time ? $f->gather_time.' uur' : null, $f->gather_place])->filter()->join(' · ') }}</dd>
    @endif
</dl>
