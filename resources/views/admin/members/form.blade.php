@extends('layouts.app', ['title' => $member->exists ? $member->name : 'Lid uitnodigen'])

@section('content')
<div class="stack">
    <p><a href="{{ route('admin.members.index') }}">← Teamleden</a></p>
    <h1>{{ $member->exists ? $member->name : 'Lid uitnodigen' }}</h1>

    <form method="post" action="{{ $member->exists ? route('admin.members.update', $member) : route('admin.members.store') }}" class="card">
        @csrf
        @if ($member->exists) @method('put') @endif
        <label class="field"><span>Naam</span>
            <input type="text" name="name" value="{{ old('name', $member->name) }}" required maxlength="100">
            @error('name')<span class="error-text">{{ $message }}</span>@enderror
        </label>
        <label class="field"><span>E-mailadres</span>
            <input type="email" name="email" value="{{ old('email', $member->email) }}" required maxlength="191" inputmode="email">
            @error('email')<span class="error-text">{{ $message }}</span>@enderror
        </label>
        <label class="field"><span>Telefoonnummer (optioneel)</span>
            <input type="tel" name="phone" value="{{ old('phone', $member->phone) }}" maxlength="32">
            @error('phone')<span class="error-text">{{ $message }}</span>@enderror
        </label>
        @unless ($member->exists)
            <p class="muted">Het nieuwe lid krijgt een e-mail met een eenmalige link ({{ config('padel.tokens.invite_hours') }} uur geldig) om zelf een wachtwoord in te stellen.</p>
        @endunless
        <button class="btn btn--primary btn--block" type="submit">{{ $member->exists ? 'Opslaan' : 'Uitnodiging versturen' }}</button>
    </form>

    @if ($member->exists && $member->is_active)
        <section class="card stack-sm">
            <h2>Account</h2>
            <p>Rol: <strong>{{ $member->role->label() }}</strong> · {{ $member->hasPassword() ? 'Account geactiveerd' : 'Uitnodiging nog niet geaccepteerd' }}
                @if ($member->last_login_at)· laatst ingelogd {{ $member->last_login_at->diffForHumans() }}@endif</p>

            @unless ($member->hasPassword())
                <form method="post" action="{{ route('admin.members.invite', $member) }}">
                    @csrf
                    <button class="btn" type="submit">Uitnodiging opnieuw sturen</button>
                </form>
                <form method="post" action="{{ route('admin.members.invite.revoke', $member) }}">
                    @csrf @method('delete')
                    <button class="btn btn--danger" type="submit" data-confirm="Uitnodiging voor {{ $member->name }} intrekken? Het lid wordt verwijderd en de link in de mail werkt niet meer.">Uitnodiging intrekken</button>
                </form>
            @endunless

            @if ($member->id !== auth()->id() && $member->hasPassword())
                <form method="post" action="{{ route('admin.members.deactivate', $member) }}">
                    @csrf
                    <button class="btn btn--danger" type="submit" data-confirm="{{ $member->name }} deactiveren? Komende selecties en taken vervallen; eerdere wedstrijdgegevens blijven bewaard.">Lid deactiveren (vertrekt)</button>
                </form>
            @endif
        </section>

        @if ($member->id === auth()->id() && ($candidates ?? collect())->isNotEmpty())
            <details class="disclosure">
                <summary>Aanvoerderschap overdragen</summary>
                <p class="muted">Er is steeds één aanvoerder. Na overdracht ben jij gewoon teamlid.</p>
                @foreach ($candidates as $c)
                    <form method="post" action="{{ route('admin.members.captain', $c) }}" class="field">
                        @csrf
                        <button class="btn btn--block" type="submit" data-confirm="Aanvoerderschap overdragen aan {{ $c->name }}? Je verliest zelf toegang tot Beheer.">Overdragen aan {{ $c->name }}</button>
                    </form>
                @endforeach
            </details>
        @endif
    @endif
</div>
@endsection
