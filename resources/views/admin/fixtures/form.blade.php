@extends('layouts.app', ['title' => $fixture->exists ? 'Wedstrijd wijzigen' : 'Nieuwe wedstrijd'])

@section('content')
<div class="stack">
    <p><a href="{{ $fixture->exists ? route('fixtures.show', $fixture) : route('fixtures.index') }}">← Terug</a></p>
    <h1>{{ $fixture->exists ? 'Wedstrijd wijzigen' : 'Nieuwe wedstrijd' }}</h1>
    <p class="muted">{{ $competition->label() }} · team {{ $competition->team_name }}</p>

    @if ($fixture->exists)
        <div class="callout callout--warn"><p>Wijzig je de datum of tijd, dan moeten beschikbaarheid, selectie en taken opnieuw bevestigd worden. Betrokken spelers krijgen bericht.</p></div>
    @endif

    <form method="post" action="{{ $fixture->exists ? route('admin.fixtures.update', $fixture) : route('admin.fixtures.store') }}" class="card">
        @csrf
        @if ($fixture->exists) @method('put') @endif

        <label class="field"><span>Tegenstander</span>
            <input type="text" name="opponent" value="{{ old('opponent', $fixture->opponent) }}" required maxlength="150">
            @error('opponent')<span class="error-text">{{ $message }}</span>@enderror
        </label>

        <div class="field-row">
            <label class="field"><span>Datum</span>
                <input type="date" name="date" value="{{ old('date', $fixture->starts_at?->format('Y-m-d')) }}" required>
                @error('date')<span class="error-text">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Aanvang</span>
                <input type="time" name="time" value="{{ old('time', $fixture->starts_at?->format('H:i')) }}" required>
                @error('time')<span class="error-text">{{ $message }}</span>@enderror
            </label>
        </div>

        <fieldset class="field">
            <legend>Thuis of uit</legend>
            <div class="segmented">
                <label class="option"><input type="radio" name="is_home" value="1" @checked((string) old('is_home', (int) $fixture->is_home) === '1')> <span class="option__text"><strong>Thuis</strong><small>Hapjes nodig</small></span></label>
                <label class="option"><input type="radio" name="is_home" value="0" @checked((string) old('is_home', (int) $fixture->is_home) === '0')> <span class="option__text"><strong>Uit</strong><small>Chauffeur nodig</small></span></label>
            </div>
            @error('is_home')<span class="error-text">{{ $message }}</span>@enderror
        </fieldset>

        <label class="field"><span>Vereniging</span>
            <input type="text" name="venue_club" value="{{ old('venue_club', $fixture->venue_club) }}" maxlength="150">
        </label>
        <label class="field"><span>Locatie (hal, baan)</span>
            <input type="text" name="venue_location" value="{{ old('venue_location', $fixture->venue_location) }}" maxlength="150">
        </label>
        <label class="field"><span>Adres</span>
            <input type="text" name="venue_address" value="{{ old('venue_address', $fixture->venue_address) }}" maxlength="250" placeholder="Straat 1, 1234 AB Plaats">
        </label>

        <div class="field-row">
            <label class="field"><span>Vertrek / aanwezig om</span>
                <input type="time" name="gather_time" value="{{ old('gather_time', $fixture->gather_time) }}">
                @error('gather_time')<span class="error-text">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Verzamelplek</span>
                <input type="text" name="gather_place" value="{{ old('gather_place', $fixture->gather_place) }}" maxlength="200">
            </label>
        </div>
        <small class="muted field">Bij uitwedstrijden zijn vertrektijd en verzamelplek nodig; ontbreken ze, dan staat dat duidelijk bij de wedstrijd.</small>

        <label class="field"><span>Bijzonderheden (optioneel)</span>
            <textarea name="notes" maxlength="2000">{{ old('notes', $fixture->notes) }}</textarea>
        </label>

        <details class="disclosure field">
            <summary>MijnKNLTB (optioneel)</summary>
            <label class="field"><span>Link naar de wedstrijd</span>
                <input type="url" name="knltb_url" value="{{ old('knltb_url', $fixture->knltb_url) }}" maxlength="500">
                @error('knltb_url')<span class="error-text">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Extern wedstrijd-ID</span>
                <input type="text" name="external_id" value="{{ old('external_id', $fixture->external_id) }}" maxlength="64">
            </label>
        </details>

        <button class="btn btn--primary btn--block" type="submit">Opslaan</button>
    </form>
</div>
@endsection
