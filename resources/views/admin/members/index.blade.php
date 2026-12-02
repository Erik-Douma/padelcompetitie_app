@extends('layouts.app', ['title' => 'Teamleden'])

@section('content')
<div class="stack">
    <p><a href="{{ route('admin.dashboard') }}">← Beheer</a></p>
    <div class="card__head">
        <h1>Teamleden</h1>
        <a class="btn btn--primary btn--small" href="{{ route('admin.members.create') }}">+ Lid uitnodigen</a>
    </div>

    <section class="card">
        <ul class="people">
            @foreach ($active as $m)
                <li>
                    <x-avatar :user="$m" />
                    <span class="people__main">
                        <a class="people__name" href="{{ route('admin.members.edit', $m) }}">{{ $m->name }}</a>
                        <span class="people__meta">{{ $m->email }}@if ($m->phone) · {{ $m->phone }}@endif</span>
                    </span>
                    <span class="people__aside">
                        @if ($m->isCaptain())<x-badge tone="accent">Aanvoerder</x-badge>@endif
                        @if (! $m->hasPassword())
                            <x-badge tone="warn">Uitnodiging open</x-badge>
                            <form method="post" action="{{ route('admin.members.invite.revoke', $m) }}">
                                @csrf @method('delete')
                                <button class="btn btn--small btn--ghost" type="submit"
                                        data-confirm="Uitnodiging voor {{ $m->name }} ({{ $m->email }}) intrekken? Het lid wordt verwijderd en de link in de mail werkt niet meer.">Intrekken</button>
                            </form>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    </section>

    @if ($inactive->isNotEmpty())
        <h2 class="section-title">Oud-leden (gedeactiveerd)</h2>
        <section class="card">
            <ul class="people">
                @foreach ($inactive as $m)
                    <li>
                        <x-avatar :user="$m" size="sm" />
                        <span class="people__main">
                            <span class="people__name">{{ $m->name }}</span>
                            <span class="people__meta">Gedeactiveerd {{ $m->deactivated_at?->translatedFormat('j F Y') }}</span>
                        </span>
                        @if ($m->hasPassword())
                            <form method="post" action="{{ route('admin.members.reactivate', $m) }}">
                                @csrf
                                <button class="btn btn--small" type="submit">Weer actief maken</button>
                            </form>
                        @else
                            <form method="post" action="{{ route('admin.members.invite.revoke', $m) }}">
                                @csrf @method('delete')
                                <button class="btn btn--small btn--ghost" type="submit"
                                        data-confirm="{{ $m->name }} definitief verwijderen? Dit lid heeft zijn uitnodiging nooit geaccepteerd.">Verwijderen</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
