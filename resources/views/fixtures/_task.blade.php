{{-- Rijden (uit) of hapjes (thuis). Verwacht $o (FixtureOverview). --}}
@php($f = $o->fixture)
@php($me = auth()->user())
@php($type = $f->taskType())
@php($task = $o->task)
@php($canAct = $f->isOpenForChanges() && $o->isSelected($me) && ! $o->pendingWithdrawalOf($me))

<section class="card" aria-labelledby="taak-{{ $f->id }}">
    <div class="card__head">
        <h2 id="taak-{{ $f->id }}">{{ $type === \App\Enums\TaskType::Driver ? 'Wie rijdt?' : 'Wie regelt de hapjes?' }}</h2>
        @if ($task && ! $o->isTaskStale())
            <x-badge tone="ok">Geregeld</x-badge>
        @elseif ($task)
            <x-badge tone="warn">Opnieuw bevestigen</x-badge>
        @else
            <x-badge tone="warn">{{ $type->openLabel() }}</x-badge>
        @endif
    </div>

    @if ($task)
        <ul class="people">
            <li>
                <x-avatar :user="$task->user" />
                <span class="people__main">
                    <span class="people__name">{{ $task->user->name }}{{ $task->user_id === $me->id ? ' (jij)' : '' }}</span>
                    <span class="people__meta">
                        {{ $type === \App\Enums\TaskType::Driver ? 'Rijdt' : 'Regelt de hapjes' }}@if ($task->note): “{{ $task->note }}”@endif
                    </span>
                </span>
            </li>
        </ul>
        @if (! $f->is_home)
            <p class="muted">Vertrek {{ $f->gather_time ? $f->gather_time.' uur' : '(tijd nog niet bekend)' }} · {{ $f->gather_place ?: 'verzamelplek nog niet bekend' }}</p>
        @endif

        @if ($canAct && $task->user_id === $me->id)
            @if ($o->isTaskStale() || $f->is_home)
                <form method="post" action="{{ route('fixtures.task.claim', $f) }}" class="stack-sm">
                    @csrf
                    @if ($f->is_home)
                        <label class="field"><span>Wat neem je mee? (optioneel)</span>
                            <input type="text" name="note" maxlength="200" value="{{ $task->note }}" placeholder="Bijv. bitterballen en fris">
                        </label>
                    @endif
                    <button class="btn btn--primary btn--block" type="submit">
                        {{ $o->isTaskStale() ? '✓ Ik doe het nog steeds op de nieuwe datum' : 'Opslaan' }}
                    </button>
                </form>
            @endif
            <form method="post" action="{{ route('fixtures.task.release', $f) }}">
                @csrf @method('delete')
                <button class="btn btn--ghost" type="submit" data-confirm="Taak teruggeven? De anderen zien dat hij weer open staat.">Taak teruggeven</button>
            </form>
        @endif
    @else
        <p>{{ $type === \App\Enums\TaskType::Driver ? 'Er is één chauffeur nodig voor de vier spelers.' : 'Eén van de spelers regelt de hapjes.' }}</p>
        @if ($canAct)
            <form method="post" action="{{ route('fixtures.task.claim', $f) }}" class="stack-sm">
                @csrf
                @if ($f->is_home)
                    <label class="field"><span>Wat neem je mee? (optioneel)</span>
                        <input type="text" name="note" maxlength="200" placeholder="Bijv. bitterballen en fris">
                    </label>
                @endif
                <button class="btn btn--primary btn--block" type="submit">{{ $type->claimLabel() }}</button>
            </form>
        @elseif ($f->isOpenForChanges())
            <p class="muted">Alleen de geselecteerde spelers kunnen dit oppakken.</p>
        @endif
    @endif
</section>
