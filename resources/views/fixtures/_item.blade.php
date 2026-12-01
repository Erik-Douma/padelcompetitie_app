{{-- Compacte regel in een wedstrijdenlijst. Verwacht $o (FixtureOverview). --}}
@php($f = $o->fixture)
@php([$tone, $label] = $o->statusLabel())
<a href="{{ route('fixtures.show', $f) }}" class="card fixture-item {{ $f->isCancelled() ? 'card--cancelled' : '' }}">
    <span class="fixture-item__date" aria-hidden="true">
        <span class="fixture-item__day">{{ $f->starts_at->translatedFormat('D') }}</span>
        <span class="fixture-item__num">{{ $f->starts_at->format('j') }}</span>
        <span class="fixture-item__month">{{ $f->starts_at->translatedFormat('M') }}</span>
    </span>
    <span class="fixture-item__body">
        <span class="fixture-item__title">{{ $f->title() }}</span>
        <span class="fixture-item__meta">{{ ucfirst($f->dateLabel()) }} · {{ $f->timeLabel() }}@if ($f->venue_club) · {{ $f->venue_club }}@endif</span>
        <span class="fixture-item__badges">
            <x-badge :tone="$tone">{{ $label }}</x-badge>
            @unless ($f->isCancelled() || $f->isPast())
                <x-badge :tone="$o->isSelectionComplete() ? 'ok' : 'warn'">{{ $o->selectedCount() }}/{{ $o->teamSize() }} spelers</x-badge>
                @if ($o->isSelected(auth()->user()))
                    <x-badge tone="accent">Jij speelt</x-badge>
                @elseif (($mine = $o->currentStatusOf(auth()->user())) !== null)
                    <x-badge :tone="$mine->tone()">Jij: {{ mb_strtolower($mine->label()) }}</x-badge>
                @else
                    <x-badge tone="warn">Jij: nog niet gereageerd</x-badge>
                @endif
            @endunless
        </span>
    </span>
</a>
