{{-- Selectie: wie speelt er. Aanvoerder beheert hier ook selectie en afmeldingen. Verwacht $o. --}}
@php($f = $o->fixture)
@php($me = auth()->user())
@php($manage = $me->isCaptain() && $f->isOpenForChanges())
@php($size = $o->teamSize())

<section class="card" aria-labelledby="selectie-{{ $f->id }}">
    <div class="card__head">
        <h2 id="selectie-{{ $f->id }}">Selectie</h2>
        @if ($o->isSelectionComplete())
            <x-badge tone="ok">Compleet: {{ $size }} van {{ $size }}</x-badge>
        @else
            <x-badge tone="warn">Onvolledig: {{ $o->selectedCount() }} van {{ $size }}</x-badge>
        @endif
    </div>

    @if ($o->selectionNeedsReconfirm())
        <div class="callout callout--warn">
            <p>De datum is gewijzigd; de aanvoerder moet de selectie opnieuw bevestigen.</p>
            @if ($manage)
                <form method="post" action="{{ route('admin.fixtures.selection.confirm', $f) }}">
                    @csrf
                    <button class="btn btn--small btn--dark" type="submit">Selectie bevestigen</button>
                </form>
            @endif
        </div>
    @endif

    @if ($o->pendingWithdrawals->isNotEmpty())
        @foreach ($o->pendingWithdrawals as $w)
            <div class="callout callout--danger">
                <p><strong>Afmelding wacht op verwerking:</strong> {{ $w->user->name }}@if ($w->reason) – “{{ $w->reason }}”@endif</p>
                @if ($manage)
                    <div class="btn-row">
                        <form method="post" action="{{ route('admin.withdrawals.process', $w) }}">
                            @csrf
                            <button class="btn btn--small btn--dark" type="submit">Afmelding verwerken</button>
                        </form>
                        <form method="post" action="{{ route('admin.withdrawals.reject', $w) }}">
                            @csrf
                            <button class="btn btn--small" type="submit" data-confirm="Afmelding niet doorvoeren? {{ $w->user->firstName() }} blijft in de selectie.">Niet doorvoeren</button>
                        </form>
                    </div>
                @endif
            </div>
        @endforeach
    @endif

    @if ($o->selected->isEmpty())
        <p class="muted">Nog niemand geselecteerd.</p>
    @else
        <ul class="people">
            @foreach ($o->selected as $p)
                <li>
                    <x-avatar :user="$p" />
                    <span class="people__main">
                        <span class="people__name">{{ $p->name }}{{ $p->id === $me->id ? ' (jij)' : '' }}</span>
                        <span class="people__meta">
                            @if ($o->task?->user_id === $p->id) {{ $f->is_home ? 'Regelt de hapjes' : 'Rijdt' }} · @endif
                            @if ($o->pendingWithdrawalOf($p)) Afmelding openstaand ·
                            @elseif ($o->currentStatusOf($p) !== \App\Enums\AvailabilityStatus::Available) Moet nieuwe datum bevestigen · @endif
                            @if ($p->phoneHref())<a class="phone" href="{{ $p->phoneHref() }}">{{ $p->phone }}</a>@endif
                        </span>
                    </span>
                    @if ($manage && ! $o->pendingWithdrawalOf($p))
                        <form method="post" action="{{ route('admin.fixtures.withdraw', [$f, $p]) }}">
                            @csrf
                            <button class="btn btn--small btn--ghost" type="submit"
                                    data-confirm="Afmelding van {{ $p->name }} verwerken? Hij/zij wordt niet beschikbaar en de plek komt vrij.">Afmelden</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($manage)
        @php($candidates = $o->members->filter(fn ($u) => $o->isSelected($u) || $o->currentStatusOf($u) === \App\Enums\AvailabilityStatus::Available))
        <details class="disclosure" @if (! $o->isSelectionComplete()) open @endif>
            <summary>Selectie aanpassen</summary>
            @if ($candidates->isEmpty())
                <p class="muted">Nog niemand heeft zich beschikbaar gemeld.</p>
            @else
                <form method="post" action="{{ route('admin.fixtures.selection', $f) }}" data-max-select="{{ $size }}">
                    @csrf @method('put')
                    <p class="muted">Kies maximaal {{ $size }} spelers die beschikbaar zijn. Een onvolledige selectie mag je opslaan.</p>
                    <div class="option-list">
                        @foreach ($candidates as $u)
                            <label class="option">
                                <input type="checkbox" name="players[]" value="{{ $u->id }}" @checked($o->isSelected($u))>
                                <x-avatar :user="$u" size="sm" />
                                <span class="option__text">
                                    <strong>{{ $u->name }}</strong>
                                    <small>{{ $o->currentStatusOf($u)?->label() ?? 'Moet nieuwe datum nog bevestigen' }}</small>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <p class="muted" data-select-count aria-live="polite"></p>
                    <button class="btn btn--dark btn--block" type="submit">Selectie opslaan</button>
                </form>
            @endif
        </details>
    @endif
</section>
