@extends('layouts.app', ['title' => 'Archief'])

@section('content')
<div class="stack">
    <p><a href="{{ route('fixtures.index') }}">← Wedstrijden</a></p>
    <h1>Archief</h1>
    @forelse ($competitions as $c)
        <a class="card fixture-item" href="{{ route('archive.show', $c) }}">
            <span class="fixture-item__body">
                <span class="fixture-item__title">{{ $c->name }}</span>
                <span class="fixture-item__meta">Seizoen {{ $c->season }} · team {{ $c->team_name }} · {{ $c->fixtures_count }} wedstrijden</span>
            </span>
        </a>
    @empty
        <div class="card"><p>Er zijn nog geen gearchiveerde competities.</p></div>
    @endforelse
</div>
@endsection
