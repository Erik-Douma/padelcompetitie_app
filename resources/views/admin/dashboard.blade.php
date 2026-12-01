@extends('layouts.app', ['title' => 'Beheer'])

@section('content')
<div class="stack">
    <h1>Beheer</h1>
    @if ($competition)
        <p class="muted">Actief: <strong>{{ $competition->label() }}</strong> · team {{ $competition->team_name }}</p>
    @else
        <div class="callout callout--warn"><p>Er is geen actieve competitie. <a href="{{ route('admin.competitions.create') }}">Maak er een aan.</a></p></div>
    @endif

    <div class="tiles">
        <a class="tile" href="{{ route('admin.fixtures.create') }}"><strong>+ Wedstrijd</strong><span>Nieuwe wedstrijd invoeren</span></a>
        <a class="tile" href="{{ route('fixtures.index') }}"><strong>Wedstrijden</strong><span>Selectie, afmeldingen, wijzigen</span>
            @if ($pendingWithdrawals)<x-badge tone="danger">{{ $pendingWithdrawals }} afmelding(en)</x-badge>@endif</a>
        <a class="tile" href="{{ route('admin.members.index') }}"><span class="tile__count">{{ $memberCount }}</span><strong>Teamleden</strong>
            @if ($pendingInvites)<span>{{ $pendingInvites }} uitnodiging(en) open</span>@endif</a>
        <a class="tile" href="{{ route('admin.competitions.index') }}"><strong>Competities</strong><span>Nieuw seizoen, archiveren</span></a>
        <a class="tile" href="{{ route('admin.settings.edit') }}"><strong>Herinneringen</strong><span>Momenten en tijdstip</span></a>
        <a class="tile" href="{{ route('admin.notifications') }}"><strong>Meldingen</strong><span>Verzonden en mislukte berichten</span>
            @if ($failedNotifications)<x-badge tone="danger">{{ $failedNotifications }} mislukt</x-badge>@endif</a>
        <a class="tile" href="{{ route('admin.log') }}"><strong>Logboek</strong><span>Belangrijke aanpassingen</span></a>
    </div>
</div>
@endsection
