{{-- Uebertragen aus app/kontakt/page.tsx der Quelle. --}}
@extends('layouts.base')

@section('title', 'Kontakt')
@section('description', 'Anschrift, Telefonnummer, E-Mail und Öffnungszeiten von Hotel und Restaurant Alter Telegraf · Hendl-Eck in Graz.')
@section('canonical', '/kontakt')

@php($b = config('site.betrieb'))
@php($a = config('site.anschrift'))
@php($k = config('site.kontakt'))
@php($z = config('site.zeiten'))

@section('body')
<x-legal-shell titel="Kontakt">
    <x-slot:einleitung>
        <p>Am schnellsten erreichen Sie uns telefonisch. Für Zimmerbuchungen und Tischreservierungen gibt es außerdem die Formulare auf dieser
            Website.</p>
    </x-slot:einleitung>

    <x-legal-section titel="So erreichen Sie uns">
        <dl>
            <dt>Telefon</dt>
            <dd><a href="tel:{{ $k['telefonRoh'] }}">{{ $k['telefon'] }}</a></dd>
            <dt>E-Mail</dt>
            <dd><a href="mailto:{{ $k['email'] }}">{{ $k['email'] }}</a></dd>
            <dt>Fax</dt>
            <dd>{{ $k['fax'] }}</dd>
            <dt>Anschrift</dt>
            <dd>{{ $b['name'] }} · {{ $b['zusatz'] }}<br>{{ $a['strasse'] }}<br>{{ $a['plz'] }} {{ $a['stadt'] }}<br>{{ $a['land'] }}</dd>
        </dl>
    </x-legal-section>

    <x-legal-section titel="Zeiten">
        <dl>
            <dt>Rezeption</dt>
            <dd>{{ $z['rezeption'] }}</dd>
            <dt>Restaurant</dt>
            <dd>{{ $z['restaurant'] }}<br>{{ $z['ruhetag'] }}</dd>
        </dl>
    </x-legal-section>

    <x-legal-section titel="Zimmer und Tisch">
        <ul>
            <li><a href="/hotel/buchen">Zimmer online buchen</a> – mit Preisübersicht und sofortiger Bestätigung.</li>
            <li><a href="/restaurant#reservieren">Tisch reservieren</a> – wir bestätigen Ihre Anfrage persönlich.</li>
            <li><a href="/restaurant/gassenverkauf">Gassenverkauf</a> – zum Mitnehmen.</li>
        </ul>
    </x-legal-section>

    <x-legal-section titel="Beschwerden">
        <p>Wenn etwas nicht gestimmt hat, sagen Sie es uns bitte direkt – am besten telefonisch oder per E-Mail. Verantwortlich ist
            {{ config('site.medieninhaber.firma') }}; die vollständigen Angaben stehen im <a href="/impressum">Impressum</a>.</p>
    </x-legal-section>
</x-legal-shell>
@endsection
