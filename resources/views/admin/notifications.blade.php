@extends('layouts.app', ['title' => 'Meldingen'])

@section('content')
@php($labels = ['pending' => ['warn', 'Wacht'], 'sent' => ['ok', 'Verstuurd'], 'cancelled' => ['muted', 'Vervallen'], 'failed' => ['danger', 'Mislukt']])
<div class="stack">
    <p><a href="{{ route('admin.dashboard') }}">← Beheer</a></p>
    <h1>Meldingen</h1>
    <p class="muted">Herinneringen en wijzigingsberichten. Vervallen berichten waren bij verzending niet meer van toepassing.</p>
    <section class="card">
        <ul class="log-list">
            @forelse ($messages as $m)
                @php([$tone, $label] = $labels[$m->status] ?? ['muted', $m->status])
                <li>
                    <x-badge :tone="$tone">{{ $label }}</x-badge>
                    <strong>{{ $m->user?->name }}</strong>@if ($m->fixture) · {{ $m->fixture->shortDateLabel() }} {{ $m->fixture->opponent }}@endif<br>
                    {{ $m->line }}<br>
                    <span class="muted">
                        {{ $m->created_at->translatedFormat('j M H:i') }}
                        @if ($m->channels_used) · via {{ $m->channels_used }}@endif
                        @if ($m->cancel_reason) · {{ $m->cancel_reason }}@endif
                        @if ($m->last_error) · fout: {{ \Illuminate\Support\Str::limit($m->last_error, 120) }}@endif
                    </span>
                </li>
            @empty
                <li class="muted">Nog geen meldingen.</li>
            @endforelse
        </ul>
    </section>
    @include('admin._pager', ['p' => $messages])
</div>
@endsection
