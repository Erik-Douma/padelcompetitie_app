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
                        @if (! $m->hasPassword())<x-badge tone="warn">Uitnodiging open</x-badge>@endif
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
                        <form method="post" action="{{ route('admin.members.reactivate', $m) }}">
                            @csrf
                            <button class="btn btn--small" type="submit">Weer actief maken</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
