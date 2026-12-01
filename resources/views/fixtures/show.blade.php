@extends('layouts.app', ['title' => $fixture->title()])

@section('content')
@php([$tone, $label] = $o->statusLabel())
<div class="stack">
    <p><a href="{{ $fixture->competition->isActive() ? route('fixtures.index') : route('archive.show', $fixture->competition) }}">← Alle wedstrijden</a></p>

    <section class="card card--hero {{ $fixture->isCancelled() ? 'card--cancelled' : '' }}">
        <div class="card__head">
            <div>
                <div class="card__eyebrow">{{ $fixture->competition->team_name }} · {{ $fixture->competition->name }}</div>
                <h1 class="card__title">{{ $fixture->title() }}</h1>
            </div>
            <x-badge :tone="$tone">{{ $label }}</x-badge>
        </div>

        @if ($fixture->isCancelled())
            <div class="callout callout--danger"><p><strong>Afgelast.</strong> {{ $fixture->cancel_reason }}</p></div>
        @endif

        @include('fixtures._facts', ['f' => $fixture])

        @if ($fixture->notes)
            <div class="callout"><p><strong>Bijzonderheden</strong><br>{!! nl2br(e($fixture->notes)) !!}</p></div>
        @endif
        @if ($fixture->knltb_url)
            <p><a href="{{ $fixture->knltb_url }}" target="_blank" rel="noopener noreferrer">Bekijk op MijnKNLTB</a></p>
        @endif

        @if ($todos = $o->todos())
            <h2 class="section-title">Nog te regelen</h2>
            <ul class="todo-list">
                @foreach ($todos as [$t, $text])
                    <li class="todo--{{ $t }}">{{ $text }}</li>
                @endforeach
            </ul>
        @elseif ($o->isSettled())
            <ul class="todo-list todo-list--done"><li>Alles is geregeld</li></ul>
        @endif
    </section>

    @include('fixtures._mine')
    @include('fixtures._selection')
    @include('fixtures._task')
    @include('fixtures._team')

    @if (auth()->user()->isCaptain() && $fixture->competition->isActive())
        <section class="card">
            <h2>Beheer</h2>
            <div class="btn-row">
                <a class="btn" href="{{ route('admin.fixtures.edit', $fixture) }}">Wedstrijd wijzigen</a>
                @if ($fixture->isCancelled() && ! $fixture->hasStarted())
                    <form method="post" action="{{ route('admin.fixtures.reinstate', $fixture) }}">
                        @csrf
                        <button class="btn" type="submit" data-confirm="Afgelasting intrekken? Iedereen wordt gevraagd opnieuw te bevestigen.">Afgelasting intrekken</button>
                    </form>
                @endif
            </div>
            @if ($fixture->isOpenForChanges())
                <details class="disclosure">
                    <summary>Wedstrijd afgelasten</summary>
                    <form method="post" action="{{ route('admin.fixtures.cancel', $fixture) }}">
                        @csrf
                        <label class="field"><span>Reden (optioneel)</span>
                            <input type="text" name="reason" maxlength="200" placeholder="Bijv. baan afgekeurd">
                        </label>
                        <button class="btn btn--danger btn--block" type="submit" data-confirm="Wedstrijd afgelasten? Betrokken spelers krijgen bericht.">Afgelasten</button>
                    </form>
                </details>
            @endif
        </section>
    @endif
</div>
@endsection
