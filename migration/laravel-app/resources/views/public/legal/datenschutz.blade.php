{{-- Uebertragen aus app/datenschutz/page.tsx der Quelle. Inhalt unveraendert (rechtlicher Text). --}}
@extends('layouts.base')

@section('title', 'Datenschutzerklärung')
@section('description', 'Welche Daten wir bei Tischreservierungen, Zimmerbuchungen und Kartengarantien verarbeiten, auf welcher Rechtsgrundlage und wie lange.')
@section('canonical', '/datenschutz')

@php($m = config('site.medieninhaber'))
@php($a = config('site.anschrift'))
@php($k = config('site.kontakt'))
@php($stripe = config('site.dienstleister.stripe'))
@php($google = config('site.dienstleister.google'))
@php($dsb = config('site.stellen.datenschutzbehoerde'))

@section('body')
<x-legal-shell titel="Datenschutzerklärung">
    <x-slot:einleitung>
        <p>Diese Erklärung beschreibt, welche personenbezogenen Daten diese Website tatsächlich verarbeitet. Sie ist aus der Anwendung selbst
            abgeleitet: genannt wird nur, was im Programm vorgesehen ist.</p>
    </x-slot:einleitung>

    <x-legal-section titel="Verantwortlicher">
        <dl>
            <dt>Verantwortlicher</dt>
            <dd>{{ $m['firma'] }}<br>{{ $a['strasse'] }}<br>{{ $a['plz'] }} {{ $a['stadt'] }}, {{ $a['land'] }}</dd>
            <dt>Telefon</dt>
            <dd><a href="tel:{{ $k['telefonRoh'] }}">{{ $k['telefon'] }}</a></dd>
            <dt>E-Mail</dt>
            <dd><a href="mailto:{{ $k['email'] }}">{{ $k['email'] }}</a></dd>
        </dl>

        <x-offener-punkt>Ob ein Datenschutzbeauftragter bestellt ist, ist im Projekt nicht dokumentiert. Diese Seite behauptet daher keinen.</x-offener-punkt>
    </x-legal-section>

    <x-legal-section titel="Tischreservierung" id="reservierung">
        <p>Wenn Sie über das Reservierungsformular einen Tisch anfragen, verarbeiten wir: Vorname, Nachname, E-Mail-Adresse, Telefonnummer,
            Datum, Uhrzeit, Personenzahl und – sofern Sie eine schreiben – Ihre Nachricht.</p>

        <p><strong>Zweck:</strong> Bearbeitung und Bestätigung Ihrer Reservierung. <strong>Rechtsgrundlage:</strong> Art. 6 Abs. 1 lit. b DSGVO
            (Vertrag bzw. Vertragsanbahnung).</p>
    </x-legal-section>

    <x-legal-section titel="Zimmerbuchung" id="buchung">
        <p>Für eine Zimmerbuchung verarbeiten wir die Angaben, die das Buchungsformular verlangt: Vorname, Nachname, E-Mail-Adresse,
            Telefonnummer und Anschrift, dazu Anreise- und Abreisetag, Zimmerart, Zahl der Erwachsenen und Kinder, gewählte Zusatzleistungen, die
            Beträge Ihrer Buchung sowie eine allfällige Nachricht an uns.</p>

        <p><strong>Zweck:</strong> Abschluss und Abwicklung des Beherbergungsvertrags, Zimmerzuteilung, Rechnungsstellung und
            Kommunikation zu Ihrem Aufenthalt. <strong>Rechtsgrundlage:</strong> Art. 6 Abs. 1 lit. b DSGVO; für Aufzeichnungs- und
            Aufbewahrungspflichten zusätzlich Art. 6 Abs. 1 lit. c DSGVO.</p>

        <p>Zu jeder Buchung speichern wir außerdem die Stornierungsbedingungen in der Fassung, die Ihnen im Buchungsvorgang angezeigt wurde, samt
            dem Zeitpunkt Ihrer Bestätigung. Das dient dem Nachweis, welcher Stand vereinbart wurde, und liegt in unserem und Ihrem Interesse
            (Art. 6 Abs. 1 lit. f und lit. b DSGVO).</p>

        <x-offener-punkt>Das Programm sieht Felder für Geburtsdatum, Staatsangehörigkeit und Ausweisdaten vor, wie sie das Meldegesetz für das Gästeverzeichnis
            verlangt. Über diese Website werden sie derzeit nicht erhoben. Ob und wie die Meldepflicht abgebildet werden soll, ist offen und daher hier
            nicht als bestehende Verarbeitung beschrieben.</x-offener-punkt>
    </x-legal-section>

    <x-legal-section titel="Zahlung und Kartengarantie" id="kartengarantie">
        <p>Wird für ein Angebot eine Kartengarantie verlangt, erfolgt die Eingabe der Kartendaten ausschließlich in einem Eingabefeld, das
            {{ $stripe['name'] }} ({{ $stripe['sitz'] }}) direkt im Browser bereitstellt. Die Kartendaten werden dabei unmittelbar an
            Stripe übertragen.</p>

        <h3>Was wir speichern</h3>

        <ul>
            <li>die Kartenmarke, zum Beispiel „Visa“,</li>
            <li>die letzten vier Ziffern der Kartennummer,</li>
            <li>die Kennungen, unter denen Stripe den Zahlungsvorgang und die hinterlegte Zahlungsmethode führt,</li>
            <li>den Zeitpunkt, zu dem die Karte hinterlegt wurde, und – falls es dazu kommt – den Zeitpunkt einer Belastung.</li>
        </ul>

        <h3>Was wir nicht speichern</h3>

        <p>Die vollständige Kartennummer, die Prüfziffer (CVC) und das Ablaufdatum werden in unserer Datenbank nicht gespeichert und
            erscheinen auch in keinem Protokoll. Sie liegen ausschließlich bei Stripe.</p>

        <h3>Was eine Kartengarantie bedeutet</h3>

        <p>Eine Kartengarantie ist <strong>keine Zahlung</strong>. Es wird kein Betrag abgebucht und auch kein Betrag auf Ihrer Karte
            reserviert. Hinterlegt wird allein die Erlaubnis, die Karte später für einen genau bestimmten Zweck zu belasten: für eine
            Stornogebühr oder bei Nichtanreise, in der Höhe, die sich aus den <a href="/stornobedingungen">Stornobedingungen</a> in der
            Ihnen angezeigten Fassung ergibt. Eine Belastung für andere Zwecke oder in anderer Höhe findet nicht statt.</p>

        <p>Vor der Eingabe der Kartendaten steht der konkrete Anlass und der konkrete Höchstbetrag auf dem Bildschirm. Eine spätere Belastung
            erfordert im Haus eine gesonderte Freigabe, bei der der Betrag, die zugrunde liegende Regel und der Zeitpunkt Ihrer Bestätigung
            erneut geprüft werden. Jeder Versuch wird protokolliert.</p>

        <p><strong>Rechtsgrundlage:</strong> Art. 6 Abs. 1 lit. b DSGVO für die Abwicklung des Vertrags einschließlich der Sicherung des
            Stornoanspruchs.</p>

        <p>Eine hinterlegte Karte wird nicht länger benötigt, sobald der Aufenthalt abgewickelt und keine Stornogebühr mehr offen ist. Die
            Anwendung sieht dafür eine Funktion vor, die die Garantie beendet. Sie können die Beendigung jederzeit unter
            <a href="mailto:{{ $k['email'] }}">{{ $k['email'] }}</a> verlangen; eine Buchung, für die eine Kartengarantie verlangt wurde, kann danach
            allerdings nicht ohne neue Garantie bestehen bleiben.</p>

        <p>Welche weiteren Daten Stripe bei einer Kartenzahlung verarbeitet, beschreibt
            <a href="{{ $stripe['datenschutz'] }}" rel="noreferrer noopener" target="_blank">die Datenschutzerklärung von Stripe</a>.</p>
    </x-legal-section>

    <x-legal-section titel="E-Mail-Versand">
        <p>Bestätigungen zu Reservierungen und Buchungen versenden wir über unseren eigenen Mailserver. Zu jedem Versand protokollieren wir
            Anlass, Empfängeradresse, Betreff, Zeitpunkt, Erfolg oder Fehlermeldung. Das ist nötig, um nachvollziehen zu können, ob eine
            Bestätigung zugestellt wurde (Art. 6 Abs. 1 lit. b und lit. f DSGVO).</p>

        <x-offener-punkt>Derzeit ist der Versand noch nicht eingerichtet. Bis dahin verschicken wir keine Bestätigungen per E-Mail; der Versuch wird
            lediglich als „nicht verschickt“ protokolliert. Ihre Buchung oder Reservierung ist davon unberührt und wird regulär gespeichert. Die
            Bestätigung erhalten Sie in diesem Fall auf der Abschlussseite mit Ihrer Buchungsnummer.</x-offener-punkt>
    </x-legal-section>

    <x-legal-section titel="Kartenausschnitt auf der Restaurantseite">
        <p>Auf der Restaurantseite kann ein Kartenausschnitt von {{ $google['name'] }} angezeigt werden. Er wird
            <strong>nicht automatisch geladen</strong>: Sie sehen zunächst nur eine Schaltfläche. Erst wenn Sie sie anklicken, wird die Karte
            nachgeladen, und erst dann erhält Google Ihre IP-Adresse und Angaben zu Ihrem Browser. Ohne Klick findet keine Verbindung zu
            Google statt.</p>

        <p><strong>Rechtsgrundlage:</strong> Art. 6 Abs. 1 lit. a DSGVO – Ihre Einwilligung, die Sie mit dem Klick erteilen und durch Neuladen der
            Seite beenden. Hinweise zur Verarbeitung durch Google finden Sie in
            <a href="{{ $google['datenschutz'] }}" rel="noreferrer noopener" target="_blank">deren Datenschutzerklärung</a>. Dabei können Daten in Drittländer, insbesondere die USA,
            übermittelt werden.</p>
    </x-legal-section>

    <x-legal-section titel="Cookies und vergleichbare Technologien">
        <p>Diese Website setzt <strong>kein</strong> Analyse- oder Tracking-Werkzeug ein und bindet keine Werbenetzwerke ein. Es wird
            genau ein Cookie verwendet: eine Sitzungskennung, die ausschließlich nach einer Anmeldung im internen Verwaltungsbereich gesetzt wird. Für
            Gäste der öffentlichen Seiten wird kein Cookie gesetzt.</p>

        <p>Die verwendeten Schriften werden beim Erstellen der Website mitgeliefert und von unserem eigenen Server ausgeliefert; beim
            Betrachten der Seiten entsteht dadurch keine Verbindung zu einem Schriftanbieter.</p>

        <p>Weil keine nicht notwendigen Cookies gesetzt werden, gibt es keinen Cookie-Hinweis mit Auswahlmöglichkeiten. Sollte später ein
            Analysewerkzeug hinzukommen, ist vorher eine Einwilligungslösung erforderlich.</p>
    </x-legal-section>

    <x-legal-section titel="Server-Protokolle und Hosting">
        <p>Beim Aufruf der Website entstehen auf dem Server technische Protokolldaten, wie sie jeder Webserver führt – darunter
            IP-Adresse, Zeitpunkt, aufgerufene Adresse und Browserkennung. Sie dienen dem Betrieb und der Sicherheit (Art. 6 Abs. 1 lit. f DSGVO).</p>

        <x-offener-punkt>Hostinganbieter, Serverstandort und die Aufbewahrungsdauer der Protokolle hängen von der Produktionsumgebung ab und sind hier
            absichtlich nicht benannt, solange sie nicht bestätigt sind. Für den Anbieter ist ein Auftragsverarbeitungsvertrag nach Art. 28
            DSGVO abzuschließen; ob das erfolgt ist, ist im Projekt nicht dokumentiert.</x-offener-punkt>
    </x-legal-section>

    <x-legal-section titel="Empfänger und Auftragsverarbeiter">
        <p>Ihre Daten werden nicht verkauft und nicht für Werbung weitergegeben. Eine Übermittlung findet nur statt, soweit sie für die genannten
            Zwecke nötig oder gesetzlich geboten ist. Beteiligt sind:</p>

        <ul>
            <li>{{ $stripe['name'] }} – {{ $stripe['zweck'] }}</li>
            <li>{{ $google['name'] }} – {{ $google['zweck'] }}</li>
            <li>der Hostinganbieter dieser Website sowie der Betreiber des Mailservers</li>
            <li>der Anbieter der Datenbank, in der Reservierungen, Buchungen und Gästedaten gespeichert werden. Sie wird als verwaltete Datenbank
                bei einem eigenen Dienstleister betrieben, also nicht auf einem Rechner des Hauses und nicht beim Hostinganbieter der Website.</li>
        </ul>

        <x-offener-punkt>Ob mit allen genannten Stellen ein Auftragsverarbeitungsvertrag nach Art. 28 DSGVO besteht, ist im Projekt nicht dokumentiert. Diese Seite
            behauptet daher keinen.</x-offener-punkt>
    </x-legal-section>

    <x-legal-section titel="Speicherdauer">
        <p>Reservierungs- und Buchungsdaten bewahren wir so lange auf, wie es für die Abwicklung Ihres Aufenthalts und für die Erfüllung
            gesetzlicher Aufbewahrungspflichten nötig ist. Für Unterlagen, die der Rechnungslegung zuzuordnen sind, gilt die gesetzliche
            Aufbewahrungsfrist nach § 132 Bundesabgabenordnung von sieben Jahren. Danach werden die Daten gelöscht, soweit kein Rechtsstreit
            offen ist.</p>

        <x-offener-punkt>Ein Löschkonzept für Reservierungen und Protokolle, die keiner Aufbewahrungspflicht unterliegen, ist noch festzulegen. Die Anwendung
            löscht derzeit nichts automatisch.</x-offener-punkt>
    </x-legal-section>

    <x-legal-section titel="Ihre Rechte">
        <p>Sie haben das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung der Verarbeitung, Datenübertragbarkeit sowie das Recht,
            einer Verarbeitung auf Grundlage berechtigter Interessen zu widersprechen. Eine erteilte Einwilligung können Sie jederzeit
            widerrufen; die Rechtmäßigkeit der bis dahin erfolgten Verarbeitung bleibt davon unberührt.</p>

        <p>Wenden Sie sich dazu an <a href="mailto:{{ $k['email'] }}">{{ $k['email'] }}</a>.</p>

        <p>Sie haben außerdem das Recht, sich bei einer Aufsichtsbehörde zu beschweren. Zuständig ist die
            <a href="{{ $dsb['web'] }}" rel="noreferrer noopener" target="_blank">{{ $dsb['name'] }}</a>, {{ $dsb['anschrift'] }}.</p>
    </x-legal-section>

    <x-legal-section titel="Pflicht zur Bereitstellung">
        <p>Die im Reservierungs- und im Buchungsformular als erforderlich gekennzeichneten Angaben brauchen wir, um die Reservierung oder
            Buchung durchführen zu können. Ohne sie kann kein Vertrag zustande kommen. Eine automatisierte Entscheidungsfindung
            einschließlich Profiling findet nicht statt.</p>
    </x-legal-section>
</x-legal-shell>
@endsection
