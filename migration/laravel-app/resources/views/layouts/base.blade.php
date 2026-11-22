{{--
    Grundgeruest aller Seiten. Entspricht app/layout.tsx der Quelle:
    Titel-Vorlage "%s · Alter Telegraf", Beschreibung, Canonical, Open Graph,
    robots. Werte kommen aus config/site.php; Seiten ueberschreiben sie mit
    @section('title'), @section('description'), @section('canonical'),
    @section('robots').
--}}
@php
    // @section('x', '...') liefert bereits maskierten Text; einmal
    // zuruecksetzen, damit {{ }} unten genau einmal maskiert.
    $section = fn (string $name) => html_entity_decode(trim($__env->yieldContent($name)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $siteName = config('site.name');
    $longName = config('site.long_name');
    $pageTitle = $section('title');
    $fullTitle = $pageTitle !== '' ? $pageTitle.' · '.$siteName : $longName;
    $description = $section('description') ?: config('site.description');
    $canonicalPath = $section('canonical') ?: '/'.ltrim(request()->path(), '/');
    $canonical = rtrim(config('app.url'), '/').($canonicalPath === '/' ? '/' : $canonicalPath);
    $robots = $section('robots') ?: 'index, follow';
    $ogTitle = $section('og_title') ?: ($pageTitle !== '' ? $pageTitle : $longName);
    $ogDescription = $section('og_description') ?: config('site.og_description');
@endphp
<!DOCTYPE html>
<html lang="de" class="h-full antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- CSRF nur auf Seiten mit Sitzung (Verwaltung, Anmeldung). Oeffentliche
         Seiten laufen ohne Sitzung und setzen kein Cookie. --}}
    @if (request()->hasSession())
        <meta name="csrf-token" content="{{ csrf_token() }}">
    @endif

    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="application-name" content="{{ $longName }}">
    <meta name="robots" content="{{ $robots }}">
    <link rel="canonical" href="{{ $canonical }}">

    <meta property="og:type" content="website">
    <meta property="og:locale" content="{{ config('site.locale') }}">
    <meta property="og:site_name" content="{{ $longName }}">
    <meta property="og:title" content="{{ $ogTitle }}">
    <meta property="og:description" content="{{ $ogDescription }}">
    <meta property="og:url" content="{{ $canonical }}">

    <link rel="icon" href="/favicon.ico">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="min-h-full flex flex-col">
    @yield('body')
    @stack('scripts')
</body>
</html>
