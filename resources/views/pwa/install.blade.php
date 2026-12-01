@extends('layouts.app', ['title' => 'App installeren'])

@section('content')
<div class="stack">
    <p><a href="{{ route('profile.edit') }}">← Mijn profiel</a></p>
    <h1>App op je beginscherm</h1>
    <p>Je kunt deze website als app op je telefoon zetten. Hij opent dan schermvullend, zonder adresbalk, en kan pushmeldingen ontvangen.</p>

    <section class="card">
        <h2>iPhone (Safari)</h2>
        <ol class="steps">
            <li>Open deze site in <strong>Safari</strong>.</li>
            <li>Tik op de deelknop <span aria-hidden="true">(vierkant met pijl omhoog)</span>.</li>
            <li>Kies <strong>Zet op beginscherm</strong> en tik op <strong>Voeg toe</strong>.</li>
            <li>Open de app vanaf je beginscherm en log in.</li>
            <li>Ga naar <strong>Profiel</strong> en tik op <strong>Pushmeldingen inschakelen</strong>.</li>
        </ol>
        <p class="muted">Pushmeldingen werken op de iPhone alleen in de app op het beginscherm, vanaf iOS 16.4. In Safari zelf kan het niet.</p>
    </section>

    <section class="card">
        <h2>Android (Chrome)</h2>
        <ol class="steps">
            <li>Open deze site in <strong>Chrome</strong>.</li>
            <li>Tik op het menu <span aria-hidden="true">(⋮)</span> rechtsboven.</li>
            <li>Kies <strong>App installeren</strong> of <strong>Toevoegen aan startscherm</strong>.</li>
            <li>Open de app en ga naar <strong>Profiel</strong> om pushmeldingen in te schakelen.</li>
        </ol>
        <button class="btn btn--primary btn--block" type="button" data-install-button hidden>Nu installeren</button>
    </section>

    <section class="card">
        <h2>Liever e-mail?</h2>
        <p>Geen probleem. Kies bij <a href="{{ route('profile.edit') }}#meldingen">Mijn profiel</a> voor “Alleen e-mail”.</p>
    </section>
</div>
@endsection
