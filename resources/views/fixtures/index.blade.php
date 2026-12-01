@extends('layouts.app', ['title' => 'Wedstrijden'])

@section('content')
<div class="stack">
    <div class="card__head">
        <div>
            <h1>Wedstrijden</h1>
            @if ($competition)
                <p class="muted">{{ $competition->label() }} · team <strong>{{ $competition->team_name }}</strong>
                    @if ($competition->knltb_url)· <a href="{{ $competition->knltb_url }}" target="_blank" rel="noopener noreferrer">MijnKNLTB</a>@endif
                </p>
            @endif
        </div>
        @if (auth()->user()->isCaptain() && $competition)
            <a class="btn btn--primary btn--small" href="{{ route('admin.fixtures.create') }}">+ Wedstrijd</a>
        @endif
    </div>

    @if (! $competition)
        <div class="card"><p>Er is op dit moment geen actieve competitie.</p></div>
    @elseif ($upcoming->isEmpty() && $past->isEmpty())
        <div class="card"><p>Er zijn nog geen wedstrijden ingevoerd.</p></div>
    @endif

    @if ($upcoming->isNotEmpty())
        <h2 class="section-title">Komend</h2>
        <ul class="fixture-list">
            @foreach ($upcoming as $o)
                <li>@include('fixtures._item')</li>
            @endforeach
        </ul>
    @endif

    @if ($past->isNotEmpty())
        <h2 class="section-title">Gespeeld</h2>
        <ul class="fixture-list">
            @foreach ($past as $o)
                <li>@include('fixtures._item')</li>
            @endforeach
        </ul>
    @endif

    @if ($hasArchive)
        <p><a class="btn btn--block" href="{{ route('archive.index') }}">Archief: eerdere competities</a></p>
    @endif
</div>
@endsection
