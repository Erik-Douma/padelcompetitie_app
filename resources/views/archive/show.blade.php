@extends('layouts.app', ['title' => $competition->name])

@section('content')
<div class="stack">
    <p><a href="{{ route('archive.index') }}">← Archief</a></p>
    <div>
        <div class="card__eyebrow">Gearchiveerd</div>
        <h1>{{ $competition->name }}</h1>
        <p class="muted">Seizoen {{ $competition->season }} · team <strong>{{ $competition->team_name }}</strong>
            @if ($competition->knltb_url)· <a href="{{ $competition->knltb_url }}" target="_blank" rel="noopener noreferrer">MijnKNLTB</a>@endif
        </p>
    </div>
    <ul class="fixture-list">
        @forelse ($overviews as $o)
            @php($f = $o->fixture)
            <li>
                <a href="{{ route('fixtures.show', $f) }}" class="card fixture-item {{ $f->isCancelled() ? 'card--cancelled' : '' }}">
                    <span class="fixture-item__date" aria-hidden="true">
                        <span class="fixture-item__day">{{ $f->starts_at->translatedFormat('D') }}</span>
                        <span class="fixture-item__num">{{ $f->starts_at->format('j') }}</span>
                        <span class="fixture-item__month">{{ $f->starts_at->translatedFormat('M') }}</span>
                    </span>
                    <span class="fixture-item__body">
                        <span class="fixture-item__title">{{ $f->title() }}</span>
                        <span class="fixture-item__meta">{{ ucfirst($f->dateLabel()) }} · {{ $f->timeLabel() }}</span>
                        <span class="fixture-item__badges">
                            @if ($f->isCancelled())<x-badge tone="danger">Afgelast</x-badge>@endif
                            @if ($o->selected->isNotEmpty())<x-badge tone="muted">{{ $o->selected->pluck('name')->join(', ') }}</x-badge>@endif
                        </span>
                    </span>
                </a>
            </li>
        @empty
            <li class="card"><p>Geen wedstrijden in deze competitie.</p></li>
        @endforelse
    </ul>
</div>
@endsection
