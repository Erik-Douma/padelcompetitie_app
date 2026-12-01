@extends('layouts.app', ['title' => 'Start'])

@section('content')
<div class="stack">
    <div class="card install-hint" data-install-hint hidden>
        <p>Zet de app op je beginscherm voor snelle toegang en pushmeldingen.</p>
        <a class="btn btn--small btn--primary" href="{{ route('pwa.install') }}">Hoe?</a>
        <button class="btn btn--small btn--ghost" type="button" data-install-dismiss aria-label="Melding sluiten">Later</button>
    </div>

    @foreach ($pendingWithdrawals as $w)
        <a class="card card--attention fixture-item" href="{{ route('fixtures.show', $w->fixture) }}">
            <span class="fixture-item__body">
                <span class="fixture-item__title">Afmelding wacht op verwerking</span>
                <span class="fixture-item__meta">{{ $w->user->name }} · {{ $w->fixture->shortDateLabel() }} {{ $w->fixture->title() }}</span>
            </span>
        </a>
    @endforeach

    @if (! $competition)
        <div class="card">
            <h1>Welkom</h1>
            <p>Er is nog geen actieve competitie.@if (auth()->user()->isCaptain()) Maak er een aan via <a href="{{ route('admin.competitions.create') }}">Beheer</a>.@endif</p>
        </div>
    @elseif (! $next)
        <div class="card">
            <h1>Geen komende wedstrijden</h1>
            <p>Er staan geen wedstrijden meer gepland in {{ $competition->name }}.</p>
            @if (auth()->user()->isCaptain())<a class="btn btn--primary" href="{{ route('admin.fixtures.create') }}">Wedstrijd toevoegen</a>@endif
        </div>
    @else
        @php($f = $next->fixture)
        @php([$tone, $label] = $next->statusLabel())
        <section class="card card--hero {{ $f->isCancelled() ? 'card--cancelled' : '' }}" aria-labelledby="volgende">
            <div class="card__head">
                <div>
                    <div class="card__eyebrow">Eerstvolgende wedstrijd</div>
                    <h1 class="card__title" id="volgende">{{ $f->title() }}</h1>
                </div>
                <x-badge :tone="$tone">{{ $label }}</x-badge>
            </div>
            @if ($f->isCancelled())
                <div class="callout callout--danger"><p><strong>Afgelast.</strong> {{ $f->cancel_reason }}</p></div>
            @endif

            @include('fixtures._facts', ['f' => $f])

            @if ($todos = $next->todos())
                <h2 class="section-title">Nog te regelen</h2>
                <ul class="todo-list">
                    @foreach ($todos as [$t, $text])
                        <li class="todo--{{ $t }}">{{ $text }}</li>
                    @endforeach
                </ul>
            @elseif ($next->isSettled())
                <ul class="todo-list todo-list--done"><li>Alles is geregeld</li></ul>
            @endif

            <h2 class="section-title">Spelers ({{ $next->selectedCount() }}/{{ $next->teamSize() }})</h2>
            @if ($next->selected->isEmpty())
                <p class="muted">Nog niemand geselecteerd.</p>
            @else
                <ul class="people">
                    @foreach ($next->selected as $p)
                        <li>
                            <x-avatar :user="$p" size="sm" />
                            <span class="people__main"><span class="people__name">{{ $p->name }}</span></span>
                            @if ($next->task?->user_id === $p->id)
                                <x-badge tone="info">{{ $f->is_home ? 'Hapjes' : 'Rijdt' }}</x-badge>
                            @endif
                            @if ($next->pendingWithdrawalOf($p))<x-badge tone="danger">Afmelding</x-badge>@endif
                        </li>
                    @endforeach
                </ul>
            @endif

            <p><a class="btn btn--block btn--dark" href="{{ route('fixtures.show', $f) }}">Alle details</a></p>
        </section>

        @include('fixtures._mine', ['o' => $next])
        @if ($next->isSelected(auth()->user()) && $f->isOpenForChanges())
            @include('fixtures._task', ['o' => $next])
        @endif
    @endif

    @if ($later->isNotEmpty())
        <h2 class="section-title">Daarna</h2>
        <ul class="fixture-list">
            @foreach ($later as $o)
                <li>@include('fixtures._item')</li>
            @endforeach
        </ul>
        <p><a href="{{ route('fixtures.index') }}">Alle wedstrijden →</a></p>
    @endif
</div>
@endsection
