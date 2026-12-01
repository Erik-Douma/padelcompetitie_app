{{-- Gedeelde <head>: PWA-identiteit, huisstijl en scripts (geen inline code i.v.m. CSP). --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="{{ config('padel.colors.primary') }}">
<meta name="application-name" content="{{ config('padel.short_name') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ config('padel.short_name') }}">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="format-detection" content="telephone=no">
<meta name="robots" content="noindex, nofollow">
<title>{{ isset($title) ? $title.' – ' : '' }}{{ config('padel.app_name') }}</title>
<link rel="manifest" href="{{ route('pwa.manifest', absolute: false) }}">
<link rel="icon" type="image/png" sizes="32x32" href="/icons/favicon-32.png">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
<link rel="stylesheet" href="/css/app.css?v={{ substr(md5_file(public_path('css/app.css')), 0, 8) }}">
<link rel="stylesheet" href="{{ route('pwa.theme', absolute: false) }}">
<script src="/js/app.js?v={{ substr(md5_file(public_path('js/app.js')), 0, 8) }}" defer></script>
