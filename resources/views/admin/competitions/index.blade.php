@extends('layouts.app', ['title' => 'Competities'])

@section('content')
<div class="stack">
    <p><a href="{{ route('admin.dashboard') }}">← Beheer</a></p>
    <div class="card__head">
        <h1>Competities</h1>
        <a class="btn btn--primary btn--small" href="{{ route('admin.competitions.create') }}">+ Nieuwe competitie</a>
    </div>
    <p class="muted">De teamnaam hoort bij een competitie. Een nieuwe competitie laat eerdere teamnamen en programma's ongemoeid; de teamleden blijven hetzelfde.</p>

    @foreach ($competitions as $c)
        <section class="card">
            <div class="card__head">
                <div>
                    <h2>{{ $c->name }}</h2>
                    <p class="muted">Seizoen {{ $c->season }} · team <strong>{{ $c->team_name }}</strong> · {{ $c->fixtures_count }} wedstrijden</p>
                </div>
                <x-badge :tone="$c->isActive() ? 'ok' : 'muted'">{{ $c->isActive() ? 'Actief' : 'Gearchiveerd' }}</x-badge>
            </div>
            @if ($c->knltb_league_id || $c->knltb_team_id)
                <p class="muted">MijnKNLTB: competitie {{ $c->knltb_league_id ?: '–' }}, team {{ $c->knltb_team_id ?: '–' }}</p>
            @endif
            <div class="btn-row">
                <a class="btn btn--small" href="{{ route('admin.competitions.edit', $c) }}">Wijzigen</a>
                @if ($c->isActive())
                    <form method="post" action="{{ route('admin.competitions.archive', $c) }}">
                        @csrf
                        <button class="btn btn--small btn--danger" type="submit" data-confirm="{{ $c->name }} archiveren? Er gaan dan geen herinneringen meer uit en wijzigen kan niet meer. Het programma blijft zichtbaar in het archief.">Archiveren</button>
                    </form>
                @else
                    <a class="btn btn--small" href="{{ route('archive.show', $c) }}">Bekijken</a>
                    <form method="post" action="{{ route('admin.competitions.activate', $c) }}">
                        @csrf
                        <button class="btn btn--small" type="submit" data-confirm="{{ $c->name }} weer activeren? De huidige actieve competitie wordt gearchiveerd.">Activeren</button>
                    </form>
                @endif
            </div>
        </section>
    @endforeach
</div>
@endsection
