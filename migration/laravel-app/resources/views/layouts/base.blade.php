{{--
    Grundgeruest aller Seiten. Entspricht app/layout.tsx der Quelle:
    Titel-Vorlage "%s · Alter Telegraf", Beschreibung, Canonical, Open Graph,
    robots. Werte kommen aus config/site.php; Seiten ueberschreiben sie mit
    @section('title'), @section('description'), @section('canonical'),
    @section('robots').
--}}
@php
    $siteName = config('site.name');
    $longName = config('site.long_name');
    $pageTitle = trim($__env->yieldContent('title'));
    $fullTitle = $pageTitle !== '' ? $pageTitle.' · '.$siteName : $longName;
    $description = trim($__env->yieldContent('description')) ?: config('site.description');
    $canonicalPath = trim($__env->yieldContent('canonical')) ?: '/'.ltrim(request()->path(), '/');
    $canonical = rtrim(config('app.url'), '/').($canonicalPath === '/' ? '/' : $canonicalPath);
    $robots = trim($__env->yieldContent('robots')) ?: 'index, follow';
@endphp
<!DOCTYPE html>
<html lang="de" class="h-full antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="application-name" content="{{ $longName }}">
    <meta name="robots" content="{{ $robots }}">
    <link rel="canonical" href="{{ $canonical }}">

    <meta property="og:type" content="website">
    <meta property="og:locale" content="{{ config('site.locale') }}">
    <meta property="og:site_name" content="{{ $longName }}">
    <meta property="og:title" content="{{ $pageTitle !== '' ? $pageTitle : $longName }}">
    <meta property="og:description" content="{{ trim($__env->yieldContent('og_description')) ?: config('site.og_description') }}">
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
