@extends('layouts.app', ['title' => $competition->exists ? 'Competitie wijzigen' : 'Nieuwe competitie'])

@section('content')
<div class="stack">
    <p><a href="{{ route('admin.competitions.index') }}">← Competities</a></p>
    <h1>{{ $competition->exists ? 'Competitie wijzigen' : 'Nieuwe competitie' }}</h1>

    <form method="post" action="{{ $competition->exists ? route('admin.competitions.update', $competition) : route('admin.competitions.store') }}" class="card">
        @csrf
        @if ($competition->exists) @method('put') @endif
        <label class="field"><span>Competitienaam</span>
            <input type="text" name="name" value="{{ old('name', $competition->name) }}" required maxlength="150" placeholder="AA Drink winter Padel">
            @error('name')<span class="error-text">{{ $message }}</span>@enderror
        </label>
        <label class="field"><span>Seizoen</span>
            <input type="text" name="season" value="{{ old('season', $competition->season) }}" required maxlength="32" placeholder="2026/2027">
            @error('season')<span class="error-text">{{ $message }}</span>@enderror
        </label>
        <label class="field"><span>Teamnaam in deze competitie</span>
            <input type="text" name="team_name" value="{{ old('team_name', $competition->team_name) }}" required maxlength="100" placeholder="DE VLIEGENDE BAL 3">
            @error('team_name')<span class="error-text">{{ $message }}</span>@enderror
        </label>

        <details class="disclosure field" @if ($competition->knltb_url) open @endif>
            <summary>MijnKNLTB-verwijzing (optioneel)</summary>
            <label class="field"><span>Competitie-ID</span>
                <input type="text" name="knltb_league_id" value="{{ old('knltb_league_id', $competition->knltb_league_id) }}" maxlength="64">
                @error('knltb_league_id')<span class="error-text">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Team-ID</span>
                <input type="text" name="knltb_team_id" value="{{ old('knltb_team_id', $competition->knltb_team_id) }}" maxlength="32">
                @error('knltb_team_id')<span class="error-text">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Teampagina (https://…)</span>
                <input type="url" name="knltb_url" value="{{ old('knltb_url', $competition->knltb_url) }}" maxlength="500">
                @error('knltb_url')<span class="error-text">{{ $message }}</span>@enderror
            </label>
            <small class="muted">Wordt alleen bewaard voor een latere officiële koppeling; er wordt niets automatisch opgehaald.</small>
        </details>

        @unless ($competition->exists)
            <label class="option field">
                <input type="checkbox" name="activate" value="1" @checked(old('activate', true))>
                <span class="option__text"><strong>Direct activeren</strong>
                    <small>@if ($current) {{ $current->label() }} wordt dan gearchiveerd. @else Wordt de actieve competitie. @endif</small></span>
            </label>
        @endunless

        <button class="btn btn--primary btn--block" type="submit">Opslaan</button>
    </form>
</div>
@endsection
