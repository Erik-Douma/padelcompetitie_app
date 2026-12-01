@extends('layouts.app', ['title' => 'Team'])

@section('content')
<div class="stack">
    <h1>Team</h1>
    <section class="card">
        <ul class="people">
            @foreach ($members as $m)
                <li>
                    <x-avatar :user="$m" />
                    <span class="people__main">
                        <span class="people__name">{{ $m->name }}</span>
                        <span class="people__meta">
                            @if ($m->phoneHref())<a class="phone" href="{{ $m->phoneHref() }}">{{ $m->phone }}</a>@else Geen telefoonnummer @endif
                        </span>
                    </span>
                    @if ($m->isCaptain())<x-badge tone="accent">Aanvoerder</x-badge>@endif
                </li>
            @endforeach
        </ul>
    </section>
    <p class="muted">Deze gegevens zijn alleen zichtbaar voor ingelogde teamleden.</p>
</div>
@endsection
