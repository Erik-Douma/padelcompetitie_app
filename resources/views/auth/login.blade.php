@extends('layouts.guest', ['title' => 'Inloggen'])

@section('content')
<form method="post" action="{{ route('login') }}" class="card">
    @csrf
    <h2>Inloggen</h2>
    <label class="field"><span>E-mailadres</span>
        <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" inputmode="email">
    </label>
    <label class="field"><span>Wachtwoord</span>
        <input type="password" name="password" required autocomplete="current-password">
    </label>
    <label class="option field">
        <input type="checkbox" name="remember" value="1" checked>
        <span class="option__text">Ingelogd blijven op dit apparaat</span>
    </label>
    <button class="btn btn--primary btn--block" type="submit">Inloggen</button>
    <p><a href="{{ route('password.request') }}">Wachtwoord vergeten?</a></p>
</form>
<p class="muted">Nog geen account? De aanvoerder stuurt je een uitnodiging per e-mail.</p>
@endsection
