<!DOCTYPE html>
<html lang="nl">
<head>
    @include('partials.head')
</head>
<body data-push-key="{{ config('padel.vapid.public_key') }}">
<header class="app-header">
    <div class="app-header__inner">
        <a href="{{ route('home') }}" class="brand">
            <x-logo />
            <span class="brand__text">
                <span class="brand__name">{{ config('padel.app_name') }}</span>
                @if ($activeCompetition)
                    <span class="brand__ctx"><strong>{{ $activeCompetition->team_name }}</strong> · {{ $activeCompetition->name }}</span>
                @else
                    <span class="brand__ctx">Geen actieve competitie</span>
                @endif
            </span>
        </a>
    </div>
</header>

<main class="main" id="inhoud">
    @include('partials.flash')
    @yield('content')
</main>

<div class="offline-banner" data-offline-banner hidden role="status">
    Je bent offline. Wijzigingen kunnen pas worden opgeslagen als je weer verbinding hebt.
</div>

@php($nav = [
    ['home', 'Start', '⌂', request()->routeIs('home')],
    ['fixtures.index', 'Wedstrijden', '◷', request()->routeIs('fixtures.*', 'archive.*')],
    ['team.index', 'Team', '☺', request()->routeIs('team.*')],
    ['profile.edit', 'Profiel', '⚙', request()->routeIs('profile.*', 'pwa.install')],
])
@if (auth()->user()->isCaptain())
    @php($nav[] = ['admin.dashboard', 'Beheer', '✎', request()->routeIs('admin.*')])
@endif
<nav class="bottom-nav" aria-label="Hoofdmenu">
    <ul>
        @foreach ($nav as [$route, $label, $icon, $active])
            <li>
                <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif>
                    <span class="nav-icon" aria-hidden="true">{{ $icon }}</span>
                    <span class="nav-label">{{ $label }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>
</body>
</html>
