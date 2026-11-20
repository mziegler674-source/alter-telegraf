{{-- Uebertragen aus app/login/page.tsx der Quelle (gleiche Texte und Gestaltung). --}}
@extends('layouts.base')

@section('title', 'Anmeldung')
@section('robots', 'noindex, nofollow')

@section('body')
<main class="flex min-h-screen items-center justify-center bg-[#f5f1e8] px-6">
    <div class="w-full max-w-md">
        <div class="mb-10 text-center">
            <p class="text-sm font-semibold tracking-[0.18em] text-[#211f1b]">ALTER TELEGRAF</p>
            <p class="mt-2 text-[10px] uppercase tracking-[0.3em] text-[#b08a4a]">Administration</p>
        </div>

        <div class="border border-[#211f1b]/10 bg-white p-8 shadow-sm sm:p-10">
            <h1 class="text-3xl text-[#211f1b]">Willkommen zurück.</h1>

            <p class="mt-3 text-sm leading-6 text-[#756f64]">
                Melden Sie sich an, um Ihre Website zu verwalten.
            </p>

            <form method="POST" action="{{ route('login.attempt') }}" class="mt-8 space-y-5"
                  x-data="{ loading: false }" x-on:submit="loading = true">
                @csrf

                <div>
                    <label for="email" class="mb-2 block text-sm font-semibold text-[#211f1b]">E-Mail-Adresse</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}"
                           placeholder="ihre@email.at" autocomplete="email" required
                           class="w-full border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3.5 text-sm text-[#211f1b] outline-none transition placeholder:text-[#756f64]/60 focus:border-[#b08a4a]">
                </div>

                <div>
                    <label for="password" class="mb-2 block text-sm font-semibold text-[#211f1b]">Passwort</label>
                    <input id="password" name="password" type="password"
                           placeholder="••••••••" autocomplete="current-password" required
                           class="w-full border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3.5 text-sm text-[#211f1b] outline-none transition placeholder:text-[#756f64]/60 focus:border-[#b08a4a]">
                </div>

                @php($message = $rateLimited ?? $errors->first('email') ?: $errors->first('password'))
                @if ($message)
                    <div role="alert" class="border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        {{ $message }}
                    </div>
                @endif

                <button type="submit"
                        class="w-full bg-[#211f1b] px-6 py-4 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#3a3630] disabled:cursor-not-allowed disabled:opacity-60"
                        x-bind:disabled="loading">
                    <span x-show="!loading">Anmelden</span>
                    <span x-show="loading" x-cloak>Anmeldung läuft...</span>
                </button>
            </form>
        </div>

        <a href="/" class="mt-6 block text-center text-sm text-[#756f64] transition hover:text-[#b08a4a]">
            ← Zur Website
        </a>

        <div class="mt-8 flex justify-center">
            @include('partials.legal-links')
        </div>
    </div>
</main>
@endsection
