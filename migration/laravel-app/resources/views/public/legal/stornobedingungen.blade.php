{{-- Uebertragen aus app/stornobedingungen/page.tsx der Quelle. Texte aus der Datenbank wie in A. --}}
@extends('layouts.base')

@section('title', 'Stornobedingungen')
@section('description', 'Fristen und Gebühren bei Stornierung oder Nichtanreise einer Zimmerbuchung im Alter Telegraf in Graz.')
@section('canonical', '/stornobedingungen')

@php($k = config('site.kontakt'))
@php($q = config('site.quellen'))
@php($label = \App\Domain\Hotel\CityTax::LABEL)

@section('body')
<x-legal-shell titel="Stornobedingungen">
    <x-slot:einleitung>
        <p>Was eine Stornierung oder eine Nichtanreise kostet, hängt davon ab, wie lange sie vor dem Anreisetag erfolgt. Die folgenden Fristen
            gelten für Zimmerbuchungen über diese Website.</p>
    </x-slot:einleitung>

    @if ($richtlinien === [])
        <x-legal-section titel="Derzeit keine Bedingungen hinterlegt">
            <p>Für die aktuell angebotenen Zimmer ist keine Stornierungsregel hinterlegt. Bitte erfragen Sie die Bedingungen vor einer Buchung
                unter <a href="tel:{{ $k['telefonRoh'] }}">{{ $k['telefon'] }}</a> oder <a href="mailto:{{ $k['email'] }}">{{ $k['email'] }}</a>.</p>
        </x-legal-section>
    @else
        @foreach ($richtlinien as $r)
            <x-legal-section :titel="$r['name']">
                @if ($r['beschreibung'])
                    <p>{{ $r['beschreibung'] }}</p>
                @endif

                <ul>
                    @foreach ($r['zeilen'] as $zeile)
                        <li>{{ $zeile }}</li>
                    @endforeach
                </ul>

                <p class="text-sm text-[#756f64]">Gilt für: {{ implode(', ', $r['tarife']) }}.</p>
            </x-legal-section>
        @endforeach
    @endif

    <x-legal-section titel="Was im Buchungsvorgang passiert">
        <p>Die für Ihre Buchung geltenden Fristen stehen im letzten Schritt der Buchungsstrecke noch einmal vollständig auf dem Bildschirm, zusammen
            mit dem konkreten Datum, bis zu dem eine kostenfreie Stornierung möglich ist. Mit dem Absenden bestätigen Sie genau diesen Stand. Er
            wird zur Buchung gespeichert und gilt für diese Buchung unverändert weiter, auch wenn wir die Bedingungen später ändern.</p>

        @if (collect($richtlinien)->contains(fn ($r) => $r['freieTage'] !== null))
            <p>Eine Stornierung richten Sie bitte schriftlich an <a href="mailto:{{ $k['email'] }}">{{ $k['email'] }}</a> oder
                telefonisch an <a href="tel:{{ $k['telefonRoh'] }}">{{ $k['telefon'] }}</a>. Maßgeblich ist der Zeitpunkt, zu dem Ihre Erklärung bei uns
                eingeht.</p>
        @endif
    </x-legal-section>

    <x-legal-section titel="Nichtanreise">
        <p>Erscheinen Sie ohne Stornierung nicht, berechnen wir den oben für die Nichtanreise genannten Anteil. Wenn Sie später als geplant anreisen,
            sagen Sie uns das bitte vorher – dann bleibt das Zimmer für Sie reserviert.</p>
    </x-legal-section>

    <x-legal-section :titel="$label">
        <p>Die {{ $label }} ist eine Abgabe, die wir im Auftrag der Stadt einheben. Sie beträgt derzeit {{ $abgabeHeute }} € je Person und Nacht und
            wird pro erwachsenem Gast gerechnet.</p>

        @if ($abgabeSpaeter && $abgabeSpaeter['amount'] !== $abgabeHeute)
            <p>Für Nächte ab dem {{ $abgabeSpaeterDatum }} beträgt sie {{ $abgabeSpaeter['amount'] }} € je Person und Nacht. Die
                Buchungsstrecke rechnet jede Nacht mit dem Satz, der für diese Nacht gilt, und weist die Abgabe getrennt aus.</p>
        @endif

        <p>Bei einer Stornierung entfällt die Abgabe für die nicht in Anspruch genommenen Nächte.</p>
    </x-legal-section>

    <x-legal-section titel="Allgemeine Geschäftsbedingungen">
        <p>Ergänzend gelten die <a href="/agb">Allgemeinen Geschäftsbedingungen</a> für die Hotellerie in der vom Betrieb veröffentlichten Fassung. Bei
            Abweichungen gehen die oben genannten, Ihnen im Buchungsvorgang angezeigten Fristen vor, weil sie für Ihre Buchung ausdrücklich
            vereinbart wurden.</p>

        <p>Die vollständigen Bedingungen stehen als <a href="{{ $q['agbPdf'] }}" rel="noreferrer noopener" target="_blank">PDF in deutscher Sprache</a>
            und als <a href="{{ $q['agbPdfEnglisch'] }}" rel="noreferrer noopener" target="_blank">englische Fassung</a> zur Verfügung.</p>

        <x-offener-punkt>Die hier angezeigten Fristen stammen aus der Betriebsdatenbank und weichen von der Staffelung der veröffentlichten AGBH 2006 ab. Welche
            Staffelung künftig gelten soll, ist eine Entscheidung des Betriebs und sollte vor der Veröffentlichung geklärt werden.</x-offener-punkt>
    </x-legal-section>
</x-legal-shell>
@endsection
