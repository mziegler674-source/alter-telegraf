{{-- Uebertragen aus app/agb/page.tsx der Quelle. Inhalt unveraendert (rechtlicher Text). --}}
@extends('layouts.base')

@section('title', 'AGB für Zimmerbuchungen')
@section('description', 'Allgemeine Geschäftsbedingungen für Zimmerbuchungen im Alter Telegraf in Graz: Vertragsabschluss, Preise, An- und Abreise, Zahlung und Stornierung.')
@section('canonical', '/agb')

@php($k = config('site.kontakt'))
@php($q = config('site.quellen'))

@section('body')
<x-legal-shell titel="Allgemeine Geschäftsbedingungen">
    <x-slot:einleitung>
        <p>Für Zimmerbuchungen gelten die Allgemeinen Geschäftsbedingungen für die Hotellerie 2006 (AGBH 2006) des Fachverbands Hotellerie der
            Wirtschaftskammer Österreich in der von uns veröffentlichten Fassung, ergänzt um die unten genannten Punkte für Buchungen über diese
            Website.</p>
    </x-slot:einleitung>

    <x-legal-section titel="Vollständiger Text">
        <p>Die AGBH 2006 stehen vollständig zum Nachlesen bereit:</p>

        <ul>
            <li><a href="{{ $q['agbPdf'] }}" rel="noreferrer noopener" target="_blank">AGBH 2006 – deutsche Fassung (PDF)</a></li>
            <li><a href="{{ $q['agbPdfEnglisch'] }}" rel="noreferrer noopener" target="_blank">Terms and Conditions – English version (PDF)</a></li>
            <li><a href="{{ $q['agbSeite'] }}" rel="noreferrer noopener" target="_blank">Weitere Sprachen</a></li>
        </ul>

        <p>Die folgende Übersicht gibt die für eine Zimmerbuchung wesentlichen Punkte wieder. Maßgeblich ist der vollständige Text.</p>
    </x-legal-section>

    <x-legal-section titel="1. Zustandekommen der Buchung">
        <p>Ihre Buchungsanfrage über diese Website ist ein Angebot an uns. Der Beherbergungsvertrag kommt zustande, wenn wir die Buchung annehmen
            (AGBH 2006 Punkt 3.1). Unmittelbar nach dem Absenden sehen Sie eine Bestätigungsseite mit Ihrer Buchungsnummer. Diese Seite ist Ihr
            Nachweis – bitte notieren Sie die Nummer.</p>

        <p>Zusätzlich senden wir eine Bestätigung an die von Ihnen angegebene E-Mail-Adresse. Ob der Versand gelungen ist, steht auf der
            Bestätigungsseite. Bleibt die E-Mail aus, ist die Buchung dadurch nicht unwirksam – bitte melden Sie sich in diesem Fall unter
            <a href="tel:{{ $k['telefonRoh'] }}">{{ $k['telefon'] }}</a>, damit wir den Stand abgleichen.</p>
    </x-legal-section>

    <x-legal-section titel="2. Preise und Leistungen">
        <p>Alle Preise sind Preise in {{ $zeiten['waehrung'] }} je Zimmer und Nacht und enthalten die Umsatzsteuer. Welche Leistungen enthalten sind, steht
            beim jeweiligen Angebot: Zimmer mit oder ohne Frühstück. Zusätzliche Leistungen, die Sie im Buchungsvorgang auswählen, werden dort
            gesondert ausgewiesen.</p>

        <p>Die {{ \App\Domain\Hotel\CityTax::LABEL }} ist eine gesetzliche Abgabe und wird im Buchungsvorgang getrennt vom Zimmerpreis ausgewiesen. Einzelheiten
            dazu stehen auf der Seite <a href="/stornobedingungen">Stornobedingungen</a>.</p>
    </x-legal-section>

    <x-legal-section titel="3. An- und Abreise">
        <p>Das Zimmer steht Ihnen am Anreisetag ab {{ $zeiten['anreiseAb'] }} Uhr zur Verfügung. Am Abreisetag bitten wir, das Zimmer bis
            {{ $zeiten['abreiseBis'] }} Uhr zu verlassen (AGBH 2006 Punkt 4.1 und 4.3).</p>

        <p>Wenn Sie später als 18:00 Uhr anreisen, sagen Sie uns das bitte vorher – ohne eine solche Mitteilung besteht nach Punkt 5.2 der AGBH
            2006 keine Verpflichtung, das Zimmer darüber hinaus freizuhalten. Unsere Rezeption ist bis 22:00 Uhr besetzt.</p>
    </x-legal-section>

    <x-legal-section titel="4. Zahlung">
        <p>Sofern beim gewählten Angebot nichts anderes angegeben ist, zahlen Sie Ihren Aufenthalt vor Ort im Hotel. Eine Vorauszahlung über diese
            Website wird nicht verlangt.</p>

        <p>Wird für ein Angebot eine Kartengarantie verlangt, steht das im Buchungsvorgang ausdrücklich dabei, bevor Sie Kartendaten eingeben.
            Was dabei geschieht und was gespeichert wird, erklärt die <a href="/datenschutz#kartengarantie">Datenschutzerklärung</a>.
            Eine Kartengarantie ist keine Zahlung und keine Reservierung eines Betrags auf Ihrer Karte.</p>
    </x-legal-section>

    <x-legal-section titel="5. Stornierung und Nichtanreise">
        <p>Die Fristen und Gebühren stehen vollständig auf der Seite <a href="/stornobedingungen">Stornobedingungen</a> und werden
            Ihnen im letzten Schritt des Buchungsvorgangs erneut angezeigt. Der dort angezeigte Stand wird zu Ihrer Buchung gespeichert und gilt für
            diese Buchung unverändert weiter.</p>
    </x-legal-section>

    <x-legal-section titel="6. Kein Rücktrittsrecht für Beherbergung">
        <p>Diese Buchung schließen Sie im Fernabsatz. Für Verträge über Beherbergung zu einem bestimmten Termin besteht<strong> kein vierzehntägiges Rücktrittsrecht</strong>. Das ergibt
            sich aus § 18 Abs. 1 Z 10 des Fern- und Auswärtsgeschäfte-Gesetzes (FAGG), der Beherbergung zu anderen
            Zwecken als Wohnzwecken von diesem Recht ausnimmt, wenn der Vertrag einen bestimmten Zeitpunkt oder Zeitraum für die Leistung vorsieht.</p>

        <p>Das heißt nicht, dass Sie an die Buchung ohne jede Möglichkeit gebunden sind: Wann und in welcher Höhe Sie kostenfrei oder gegen
            Gebühr stornieren können, steht in Punkt 5 und vollständig auf der Seite <a href="/stornobedingungen">Stornobedingungen</a>. Diese
            Fristen treten an die Stelle des gesetzlichen Rücktrittsrechts.</p>
    </x-legal-section>

    <x-legal-section titel="7. Änderungen">
        <p>Änderungswünsche zu einer bestehenden Buchung richten Sie bitte an <a href="mailto:{{ $k['email'] }}">{{ $k['email'] }}</a> oder
            telefonisch an uns. Eine Änderung über die Website selbst ist derzeit nicht vorgesehen.</p>

        <p>Können wir die gebuchte Leistung aus einem Grund, den wir nicht zu vertreten haben, nicht erbringen, bemühen wir uns um eine
            gleichwertige Ersatzunterkunft (AGBH 2006 Punkt 6).</p>
    </x-legal-section>

    <x-legal-section titel="8. Tiere">
        <p>Tiere dürfen nur nach vorheriger Zustimmung und gegebenenfalls gegen ein besonderes Entgelt mitgebracht werden (AGBH 2006 Punkt 13.1).
            Bitte fragen Sie vor der Buchung an.</p>

        <x-offener-punkt>Ob und zu welchem Entgelt Tiere im Haus erlaubt sind, ist im Projekt nicht dokumentiert. Solange das offen ist, nennt diese Seite keine
            Zahl.</x-offener-punkt>
    </x-legal-section>

    <x-legal-section titel="9. Haftung">
        <p>Für die Haftung gelten die Punkte 11 und 12 der AGBH 2006 sowie die gesetzlichen Bestimmungen. Gesetzlich zwingende Rechte von
            Verbraucherinnen und Verbrauchern bleiben davon unberührt; sie werden durch diese Bedingungen nicht eingeschränkt.</p>
    </x-legal-section>

    <x-legal-section titel="10. Anwendbares Recht und Gerichtsstand">
        <p>Es gilt österreichisches Recht. Erfüllungsort ist der Ort des Betriebs (AGBH 2006 Punkt 17.1 und 17.2).</p>

        <p>Für Verbraucherinnen und Verbraucher mit Wohnsitz oder gewöhnlichem Aufenthalt in Österreich gelten die gesetzlichen
            Gerichtsstandsregeln; die in Punkt 17.3 der AGBH 2006 vorgesehene Gerichtsstandsvereinbarung betrifft ausdrücklich nur Geschäfte
            zwischen Unternehmern.</p>
    </x-legal-section>

    <x-legal-section titel="11. Beschwerden">
        <p>Beschwerden richten Sie bitte zunächst an uns, {{ config('site.medieninhaber.firma') }}, <a href="mailto:{{ $k['email'] }}">{{ $k['email'] }}</a>. Hinweise zu
            Streitbeilegungsstellen stehen im <a href="/impressum">Impressum</a>.</p>
    </x-legal-section>

    <x-legal-section titel="Hinweis zu diesem Entwurf">
        <x-offener-punkt>Diese Seite ist ein technisch vollständig eingebundener Entwurf. Die Verweise auf die AGBH 2006 geben den vom Betrieb veröffentlichten
            Text wieder; die ergänzenden Punkte beschreiben, was die Anwendung tatsächlich tut. Eine rechtliche Prüfung durch den Betrieb ist damit
            nicht ersetzt.</x-offener-punkt>
    </x-legal-section>
</x-legal-shell>
@endsection
