@extends('layouts.guest', ['title' => 'Wachtwoord vergeten'])

@section('content')
<form method="post" action="{{ route('password.email') }}" class="card">
    @csrf
    <h2>Wachtwoord vergeten</h2>
    <p>Vul je e-mailadres in. Je ontvangt een link waarmee je een nieuw wachtwoord instelt.</p>
    <label class="field"><span>E-mailadres</span>
        <input type="email" name="email" value="{{ old('email') }}" required autocomplete="email" inputmode="email">
    </label>
    <button class="btn btn--primary btn--block" type="submit">Link versturen</button>
    <p><a href="{{ route('login') }}">← Terug naar inloggen</a></p>
</form>
@endsection
