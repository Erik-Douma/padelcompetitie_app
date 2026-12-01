@extends('layouts.app', ['title' => 'Herinneringen'])

@section('content')
<div class="stack">
    <p><a href="{{ route('admin.dashboard') }}">← Beheer</a></p>
    <h1>Herinneringen</h1>
    <form method="post" action="{{ route('admin.settings.update') }}" class="card">
        @csrf @method('put')
        <label class="field"><span>Aantal dagen vóór de wedstrijd</span>
            <input type="text" name="days" value="{{ old('days', $days) }}" required inputmode="numeric" placeholder="7, 2">
            <small>Eén of meer momenten, gescheiden door komma's. Standaard: 7, 2.</small>
            @error('days')<span class="error-text">{{ $message }}</span>@enderror
        </label>
        <label class="field"><span>Verzendtijdstip</span>
            <input type="time" name="time" value="{{ old('time', $time) }}" required>
            <small>Nederlandse tijd (zomer- en wintertijd gaan automatisch goed).</small>
            @error('time')<span class="error-text">{{ $message }}</span>@enderror
        </label>
        <button class="btn btn--primary btn--block" type="submit">Opslaan</button>
    </form>
    <section class="card">
        <h2>Wie krijgt wat?</h2>
        <ul>
            <li>Leden die nog niet (opnieuw) hebben gereageerd: een beschikbaarheidsherinnering.</li>
            <li>Geselecteerde spelers, als de chauffeur of de hapjes nog niet geregeld zijn: een taakherinnering.</li>
            <li>Iedereen krijgt per wedstrijd hooguit één bericht per moment, via het kanaal dat hij zelf koos.</li>
            <li>Afgelaste, gespeelde of gearchiveerde wedstrijden krijgen geen herinneringen.</li>
        </ul>
    </section>
</div>
@endsection
