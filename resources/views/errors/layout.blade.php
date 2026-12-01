@extends('layouts.guest', ['title' => $title ?? 'Er ging iets mis'])

@section('content')
<div class="card">
    <h2>{{ $title ?? 'Er ging iets mis' }}</h2>
    <p>{{ $message ?? 'Probeer het later opnieuw.' }}</p>
    <a class="btn btn--primary btn--block" href="/">Naar de startpagina</a>
</div>
@endsection
