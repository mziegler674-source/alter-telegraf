{{-- Uebertragen aus app/impressum/page.tsx der Quelle. Inhalt unveraendert. --}}
@extends('layouts.base')

@section('title', 'Impressum')
@section('description', 'Impressum und Offenlegung nach § 5 ECG und § 25 Mediengesetz für Alter Telegraf · Hendl-Eck in Graz.')
@section('canonical', '/impressum')

@php($m = config('site.medieninhaber'))
@php($a = config('site.anschrift'))
@php($k = config('site.kontakt'))

@section('body')
<x-legal-shell titel="Impressum">
    <x-slot:einleitung>
        <p>Angaben nach § 5 E-Commerce-Gesetz, § 14 Unternehmensgesetzbuch und § 25 Mediengesetz.</p>
    </x-slot:einleitung>

    <x-legal-section titel="Medieninhaber und Betreiber">
        <dl>
            <dt>Unternehmen</dt>
            <dd>{{ $m['firma'] }}</dd>
            <dt>Rechtsform</dt>
            <dd>{{ $m['rechtsform'] }}</dd>
            <dt>Inhaber</dt>
            <dd>{{ $m['inhaber'] }}</dd>
            <dt>Anschrift</dt>
            <dd>{{ $a['strasse'] }}<br>{{ $a['plz'] }} {{ $a['stadt'] }}<br>{{ $a['land'] }}</dd>
            <dt>Firmenbuchnummer</dt>
            <dd>{{ $m['firmenbuch'] }}</dd>
            <dt>Umsatzsteuer-Identifikationsnummer</dt>
            <dd>{{ $m['uid'] }}</dd>
            <dt>Unternehmensgegenstand</dt>
            <dd>Hotel und Gastronomie</dd>
        </dl>
    </x-legal-section>

    <x-legal-section titel="Kontakt">
        <dl>
            <dt>Telefon</dt>
            <dd><a href="tel:{{ $k['telefonRoh'] }}">{{ $k['telefon'] }}</a></dd>
            <dt>Fax</dt>
            <dd>{{ $k['fax'] }}</dd>
            <dt>E-Mail</dt>
            <dd><a href="mailto:{{ $k['email'] }}">{{ $k['email'] }}</a></dd>
        </dl>

        <p>Weitere Wege und die Zeiten, zu denen die Rezeption besetzt ist, stehen auf der <a href="/kontakt">Kontaktseite</a>.</p>
    </x-legal-section>

    <x-legal-section titel="Offenlegung nach § 25 Mediengesetz">
        <p>Medieninhaber dieser Website ist {{ $m['firma'] }} mit Sitz in {{ $a['plz'] }} {{ $a['stadt'] }}. Gegenstand der Website ist die
            Darstellung des eigenen Hotel- und Gastronomiebetriebs sowie die Entgegennahme von Zimmerbuchungen und Tischreservierungen. Die
            Website verfolgt keine darüber hinausgehende grundlegende Richtung.</p>
    </x-legal-section>

    <x-legal-section titel="Streitbeilegung">
        <p>Verbraucherinnen und Verbraucher können Beschwerden zunächst direkt an uns richten. Wir bemühen uns, jede Beschwerde unmittelbar zu klären.</p>

        <p>Für außergerichtliche Streitbeilegung bei Verträgen, die über diese Website geschlossen wurden, steht in Österreich die
            <a href="{{ config('site.stellen.onlineStreitbeilegung.web') }}" rel="noreferrer noopener" target="_blank">{{ config('site.stellen.onlineStreitbeilegung.name') }}</a>
            zur Verfügung. Eine Verpflichtung zur Teilnahme an einem solchen Verfahren besteht für uns nicht.</p>
    </x-legal-section>

    <x-legal-section titel="Haftung für Verweise">
        <p>Diese Website verweist an einzelnen Stellen auf Seiten Dritter, etwa auf die Lieferdienste und auf die
            <a href="{{ config('site.quellen.website') }}" rel="noreferrer noopener" target="_blank">frühere Website des Betriebs</a>. Für deren Inhalte sind ausschließlich die jeweiligen Anbieter
            verantwortlich.</p>
    </x-legal-section>

    <x-legal-section titel="Angaben, die noch zu ergänzen sind">
        <x-offener-punkt>Firmenbuchgericht, zuständige Gewerbebehörde und die Zugehörigkeit zur Wirtschaftskammer sind im bestehenden Impressum des Betriebs
            nicht genannt und werden hier daher nicht behauptet. § 5 ECG verlangt die Nennung der Aufsichtsbehörde und der Kammer; beides ist vom
            Betreiber beizubringen, bevor die Seite veröffentlicht wird.</x-offener-punkt>

        <x-offener-punkt>Die Firmenbuchnummer ist durch eine Wirtschafts-Auskunft zur Anschrift belegt, nicht durch einen Firmenbuchauszug. Der Betreiber
            sollte sie anhand des Auszugs bestätigen.</x-offener-punkt>
    </x-legal-section>
</x-legal-shell>
@endsection
