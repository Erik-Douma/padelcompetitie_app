{{-- Mijn beschikbaarheid / afmelding. Verwacht $o (FixtureOverview). --}}
@php($f = $o->fixture)
@php($me = auth()->user())
@php($mine = $o->currentStatusOf($me))
@php($pending = $o->pendingWithdrawalOf($me))

<section class="card" aria-labelledby="mijn-{{ $f->id }}">
    <h2 id="mijn-{{ $f->id }}">Ben jij erbij?</h2>

    @if (! $f->isOpenForChanges())
        <p class="muted">
            @if ($f->isCancelled()) Deze wedstrijd is afgelast.
            @elseif (! $f->competition->isActive()) Deze competitie is gearchiveerd.
            @else Deze wedstrijd is al begonnen of gespeeld. @endif
        </p>
        @if ($mine)<p>Jouw antwoord was: <x-badge :tone="$mine->tone()">{{ $mine->label() }}</x-badge></p>@endif
    @elseif ($o->isSelected($me))
        <div class="callout callout--ok">
            <p><strong>Je bent geselecteerd om te spelen.</strong></p>
        </div>

        @if ($pending)
            <div class="callout callout--danger">
                <p><strong>Afmelding wacht op verwerking.</strong> De aanvoerder verwerkt je afmelding en zoekt een vervanger. Tot die tijd sta je nog in de selectie.</p>
            </div>
            <form method="post" action="{{ route('fixtures.withdrawal.cancel', $f) }}">
                @csrf @method('delete')
                <button class="btn btn--small" type="submit">Verzoek intrekken, ik kan toch</button>
            </form>
        @else
            @if ($mine !== \App\Enums\AvailabilityStatus::Available)
                <div class="callout callout--warn">
                    <p>De wedstrijd is verplaatst. Bevestig dat je op de nieuwe datum kunt.</p>
                </div>
                <form method="post" action="{{ route('fixtures.availability', $f) }}" class="stack-sm">
                    @csrf
                    <input type="hidden" name="status" value="available">
                    <button class="btn btn--primary btn--block" type="submit">✓ Ik kan op de nieuwe datum</button>
                </form>
            @endif
            <details class="disclosure">
                <summary>Toch niet? Afmelding doorgeven</summary>
                <form method="post" action="{{ route('fixtures.withdrawal.request', $f) }}">
                    @csrf
                    <label class="field">
                        <span>Reden (optioneel)</span>
                        <input type="text" name="reason" maxlength="500" placeholder="Bijv. ziek, werk">
                    </label>
                    <p class="muted">
                        @if ($me->isCaptain())
                            Als aanvoerder wordt je afmelding direct verwerkt; daarna kies je een vervanger.
                        @else
                            Je afmelding gaat naar de aanvoerder. Pas als hij die verwerkt, ben je uit de selectie.
                        @endif
                    </p>
                    <button class="btn btn--danger btn--block" type="submit" data-confirm="Weet je zeker dat je je wilt afmelden voor deze wedstrijd?">Afmelding doorgeven</button>
                </form>
            </details>
        @endif
    @else
        @if ($o->isStale($me))
            <div class="callout callout--warn">
                <p><strong>De datum is gewijzigd.</strong> Je antwoord was “{{ $o->availabilityOf($me)->status->label() }}”. Geef opnieuw door of je kunt.</p>
            </div>
        @elseif (! $mine)
            <p>Je hebt nog niet gereageerd.</p>
        @endif
        <div class="choice" role="group" aria-label="Jouw beschikbaarheid">
            @foreach (\App\Enums\AvailabilityStatus::cases() as $status)
                <form method="post" action="{{ route('fixtures.availability', $f) }}">
                    @csrf
                    <input type="hidden" name="status" value="{{ $status->value }}">
                    <button type="submit" class="tone-{{ $status->tone() }}" aria-pressed="{{ $mine === $status ? 'true' : 'false' }}">
                        <span class="icon" aria-hidden="true">{{ $status->icon() }}</span>
                        {{ $status->label() }}
                    </button>
                </form>
            @endforeach
        </div>
        @if ($mine === \App\Enums\AvailabilityStatus::Available)
            <p class="muted">Beschikbaar betekent nog niet dat je speelt; de aanvoerder kiest de vier spelers.</p>
        @endif
    @endif
</section>
