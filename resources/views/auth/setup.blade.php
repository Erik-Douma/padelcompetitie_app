@extends('layouts.guest', ['title' => 'Wachtwoord instellen', 'hideErrorSummary' => true])

@section('content')
@if (! $record)
    <div class="card">
        <h2>Deze link werkt niet meer</h2>
        <p>De link is verlopen of al gebruikt. Vraag een nieuwe aan via “Wachtwoord vergeten” of vraag de aanvoerder om een nieuwe uitnodiging.</p>
        <a class="btn btn--primary btn--block" href="{{ route('password.request') }}">Nieuwe link aanvragen</a>
    </div>
@else
    <form method="post" action="{{ route('password.setup', $token) }}" class="card">
        @csrf
        <h2>{{ $isInvite ? 'Welkom, '.$record->user->firstName().'!' : 'Nieuw wachtwoord' }}</h2>
        <p>{{ $isInvite ? 'Kies een wachtwoord voor je account.' : 'Kies een nieuw wachtwoord.' }} Je logt in met <strong>{{ $record->user->email }}</strong>.</p>
        <input type="hidden" name="username" value="{{ $record->user->email }}" autocomplete="username">
        <label class="field"><span>Wachtwoord</span>
            <input type="password" name="password" required minlength="10" autocomplete="new-password" autofocus>
            <small>Minimaal 10 tekens.</small>
            @error('password')<span class="error-text">{{ $message }}</span>@enderror
        </label>
        <label class="field"><span>Herhaal wachtwoord</span>
            <input type="password" name="password_confirmation" required autocomplete="new-password">
        </label>
        <button class="btn btn--primary btn--block" type="submit">Wachtwoord opslaan en inloggen</button>
    </form>
@endif
@endsection
