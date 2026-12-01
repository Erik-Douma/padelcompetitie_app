<!DOCTYPE html>
<html lang="nl">
<head>
    @include('partials.head')
</head>
<body>
<main class="main main--guest">
    <div class="auth-card">
        <div class="auth-brand">
            <x-logo />
            <h1>{{ config('padel.app_name') }}</h1>
        </div>
        @include('partials.flash')
        @yield('content')
    </div>
</main>
</body>
</html>
