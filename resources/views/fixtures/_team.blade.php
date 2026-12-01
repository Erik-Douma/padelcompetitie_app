{{-- Beschikbaarheid van het hele team. Verwacht $o. --}}
@php($groups = [
    ['Beschikbaar', 'ok', $o->membersWithStatus(\App\Enums\AvailabilityStatus::Available)],
    ['Nog onzeker', 'warn', $o->membersWithStatus(\App\Enums\AvailabilityStatus::Maybe)],
    ['Niet beschikbaar', 'danger', $o->membersWithStatus(\App\Enums\AvailabilityStatus::Unavailable)],
    ['Nog niet gereageerd', 'muted', $o->membersWithStatus(null)],
])
<section class="card" aria-labelledby="team-{{ $o->fixture->id }}">
    <h2 id="team-{{ $o->fixture->id }}">Beschikbaarheid team</h2>
    @foreach ($groups as [$label, $tone, $people])
        <div class="group-title">
            <span>{{ $label }}</span>
            <x-badge :tone="$tone">{{ $people->count() }}</x-badge>
        </div>
        @if ($people->isEmpty())
            <p class="muted">Niemand.</p>
        @else
            <ul class="people">
                @foreach ($people as $p)
                    <li>
                        <x-avatar :user="$p" size="sm" />
                        <span class="people__main">
                            <span class="people__name">{{ $p->name }}</span>
                            @if ($o->isStale($p))
                                <span class="people__meta">Eerder: {{ mb_strtolower($o->availabilityOf($p)->status->label()) }} – datum gewijzigd</span>
                            @endif
                        </span>
                        @if ($o->isSelected($p))<x-badge tone="accent">Geselecteerd</x-badge>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    @endforeach
</section>
