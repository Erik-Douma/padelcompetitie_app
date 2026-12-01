@extends('layouts.app', ['title' => 'Mijn profiel'])

@section('content')
<div class="stack">
    <h1>Mijn profiel</h1>

    <section class="card" aria-labelledby="gegevens">
        <h2 id="gegevens">Gegevens</h2>
        <div class="profile-photo">
            <x-avatar :user="$user" size="lg" />
            <div class="stack-sm">
                <form method="post" action="{{ route('profile.photo') }}" enctype="multipart/form-data" class="stack-sm">
                    @csrf
                    <label class="field">
                        <span>Profielfoto</span>
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required>
                        <small>JPG, PNG of WebP, max. 6 MB. We maken er een vierkante foto van.</small>
                        @error('photo')<span class="error-text">{{ $message }}</span>@enderror
                    </label>
                    <button class="btn btn--small" type="submit">Foto uploaden</button>
                </form>
                @if ($user->photo_path)
                    <form method="post" action="{{ route('profile.photo.delete') }}">
                        @csrf @method('delete')
                        <button class="btn btn--small btn--ghost" type="submit">Foto verwijderen</button>
                    </form>
                @endif
            </div>
        </div>

        <form method="post" action="{{ route('profile.update') }}" class="stack-sm">
            @csrf @method('put')
            <label class="field"><span>Naam</span>
                <input type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="100" autocomplete="name">
                @error('name')<span class="error-text">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Telefoonnummer</span>
                <input type="tel" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="32" autocomplete="tel">
                <small>Zichtbaar voor je teamgenoten.</small>
                @error('phone')<span class="error-text">{{ $message }}</span>@enderror
            </label>
            <div class="field"><span>E-mailadres</span>
                <p>{{ $user->email }}</p>
                <small>Om je e-mailadres te wijzigen, vraag je het de aanvoerder.</small>
            </div>
            <button class="btn btn--dark" type="submit">Opslaan</button>
        </form>
    </section>

    <section class="card" id="meldingen" aria-labelledby="meldingen-titel">
        <h2 id="meldingen-titel">Meldingen</h2>
        <form method="post" action="{{ route('profile.notifications') }}">
            @csrf @method('put')
            <fieldset>
                <legend class="sr-only">Hoe wil je herinneringen en meldingen ontvangen?</legend>
                <div class="option-list">
                    @foreach (\App\Enums\NotifyVia::cases() as $via)
                        <label class="option">
                            <input type="radio" name="notify_via" value="{{ $via->value }}" @checked($user->notify_via === $via)>
                            <span class="option__text"><strong>{{ $via->label() }}</strong></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <button class="btn btn--dark" type="submit">Voorkeur opslaan</button>
        </form>
        <p class="muted">Uitnodigingen en wachtwoordherstel komen altijd per e-mail. Kies je push, maar staat push op geen enkel apparaat aan, dan sturen we toch een e-mail zodat je niets mist.</p>

        <div class="callout" data-push-panel data-push-configured="{{ $pushConfigured ? '1' : '0' }}">
            <p><strong>Pushmeldingen op dit apparaat</strong></p>
            <p data-push-status>Bezig met controleren…</p>
            <div class="btn-row">
                <button class="btn btn--primary" type="button" data-push-enable hidden>Pushmeldingen inschakelen</button>
                <button class="btn btn--small" type="button" data-push-test hidden>Testmelding sturen</button>
                <button class="btn btn--small btn--ghost" type="button" data-push-disable hidden>Push op dit apparaat uitzetten</button>
            </div>
            <p><a href="{{ route('pwa.install') }}">Hulp bij installeren op iPhone of Android</a></p>
        </div>

        @if ($devices->isNotEmpty())
            <h3>Apparaten met push</h3>
            <ul class="people">
                @foreach ($devices as $d)
                    <li><span class="people__main"><span class="people__name">{{ $d->device_label ?: 'Apparaat' }}</span>
                        <span class="people__meta">Toegevoegd {{ $d->created_at->translatedFormat('j F Y') }}@if ($d->last_success_at) · laatst bezorgd {{ $d->last_success_at->diffForHumans() }}@endif</span></span></li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="card" aria-labelledby="wachtwoord">
        <h2 id="wachtwoord">Wachtwoord wijzigen</h2>
        <form method="post" action="{{ route('profile.password') }}">
            @csrf @method('put')
            <label class="field"><span>Huidig wachtwoord</span>
                <input type="password" name="current_password" required autocomplete="current-password">
                @error('current_password')<span class="error-text">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Nieuw wachtwoord</span>
                <input type="password" name="password" required minlength="10" autocomplete="new-password">
                <small>Minimaal 10 tekens.</small>
                @error('password')<span class="error-text">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Herhaal nieuw wachtwoord</span>
                <input type="password" name="password_confirmation" required autocomplete="new-password">
            </label>
            <button class="btn btn--dark" type="submit">Wachtwoord wijzigen</button>
        </form>
    </section>

    <form method="post" action="{{ route('logout') }}">
        @csrf
        <button class="btn btn--block" type="submit">Uitloggen</button>
    </form>
</div>
@endsection
