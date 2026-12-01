@extends('layouts.app', ['title' => 'Logboek'])

@section('content')
<div class="stack">
    <p><a href="{{ route('admin.dashboard') }}">← Beheer</a></p>
    <h1>Logboek</h1>
    <section class="card">
        <ul class="log-list">
            @forelse ($entries as $e)
                <li>
                    <strong>{{ $e->description }}</strong><br>
                    <span class="muted">{{ $e->created_at->translatedFormat('j M Y H:i') }} · {{ $e->user?->name ?? 'Systeem' }}</span>
                </li>
            @empty
                <li class="muted">Nog geen aanpassingen.</li>
            @endforelse
        </ul>
    </section>
    @include('admin._pager', ['p' => $entries])
</div>
@endsection
