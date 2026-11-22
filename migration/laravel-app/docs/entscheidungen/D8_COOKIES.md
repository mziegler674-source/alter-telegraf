# D8 – Sitzungscookie: Fakten und Vorschlag für die Datenschutzerklärung

Stand: 22.11.2026 · Status: **zur Entscheidung.** Der Rechtstext ist **nicht** geändert.

Dieses Dokument beschreibt das technische Verhalten. Es ist keine Rechtsberatung. Die endgültige Formulierung prüft und verantwortet der Betreiber, bei Bedarf mit rechtlicher Beratung.

## 1. Gemessenes Verhalten

Gemessen am 22.11.2026 an einem laufenden Laravel-Server mit der Testdatenbank, Antwort-Header `Set-Cookie`:

| Vorgang | Cookies |
|---|---|
| Aufruf jeder öffentlichen Seite (Start, Hotel, Buchungsseite, Restaurant, Rechtsseiten, Karten-PDF, Sitemap) | **keine** |
| Erstes Absenden eines Formulars: Zimmersuche, Buchung, Tischreservierung. Die Seite holt dabei `GET /api/csrf-token`. | `alter-telegraf-session` und `XSRF-TOKEN` |
| Weitere Formularaufrufe in derselben Sitzung | dieselben zwei Cookies (verlängert) |
| Aufruf öffentlicher Seiten danach | keine neuen. Der Browser sendet die vorhandenen mit. |
| Anmeldeseite `/login` und Verwaltung | `alter-telegraf-session` und `XSRF-TOKEN` |

Eigenschaften der beiden Cookies:

| Cookie | Inhalt | Laufzeit | Attribute | Zweck |
|---|---|---|---|---|
| `alter-telegraf-session` | zufällige, verschlüsselte Sitzungskennung | 7 Tage (`SESSION_LIFETIME=10080`, wie die Sitzung der Next.js-Anwendung) | `HttpOnly`, `SameSite=Lax`, in Produktion immer `Secure` | Verknüpft die Formularabsendung mit dem CSRF-Schutz. Nach der Anmeldung hält es die Anmeldung aufrecht. |
| `XSRF-TOKEN` | verschlüsselte Kopie des CSRF-Schutzwerts | 7 Tage | `SameSite=Lax`, in Produktion `Secure`. **Nicht** `HttpOnly`, weil das Laravel-Standardverhalten Skripten das Lesen erlaubt. | Schutz vor Formularmissbrauch (Cross-Site Request Forgery) |

Serverseitig zur Sitzung gespeichert (Tabelle `sessions`):
- die Sitzungskennung, der CSRF-Schutzwert, bei angemeldeten Konten die Konto-ID,
- dazu **IP-Adresse und Browserkennung (User-Agent)** sowie der Zeitpunkt der letzten Aktivität.

Abgelaufene Sitzungen löscht Laravel nebenbei: Bei etwa 2 von 100 Anfragen werden abgelaufene Zeilen entfernt. Eine Sitzung kann deshalb etwas länger als 7 Tage in der Tabelle stehen.

Kein Cookie dient der Analyse, der Werbung oder dem Wiedererkennen über Besuche hinweg zu anderen Zwecken.

### Nicht gemessen: Kartengarantie (Stripe)

Verlangt ein Tarif die Kartengarantie, lädt die Buchungsseite Stripe.js von `js.stripe.com`, genau wie die Quelle. Stripe kann dabei eigene Cookies zur Betrugsabwehr setzen. Das ließ sich ohne Stripe-Schlüssel nicht messen.
- **Offen bis zur Probe mit den Testschlüsseln.**
- Der Datenschutztext nennt Stripe bereits als Dienstleister (`config/site.php`, `dienstleister`).

## 2. Widerspruch zum heutigen Text

Die Datenschutzerklärung (unverändert aus A, `resources/views/public/legal/datenschutz.blade.php`) sagt:

> Es wird genau ein Cookie verwendet: eine Sitzungskennung, die ausschließlich nach einer Anmeldung im internen Verwaltungsbereich gesetzt wird. Für Gäste der öffentlichen Seiten wird kein Cookie gesetzt.

Das stimmt in Laravel nicht mehr:
1. Es sind **zwei** Cookies, nicht eines.
2. Sie entstehen auch **ohne Anmeldung**, sobald ein Gast ein Formular absendet.
3. Zur Sitzung werden IP-Adresse und Browserkennung gespeichert.

Der Grund ist der CSRF-Schutz (D7 in FORTSCHRITT.md). A hatte ihn für Gastformulare nicht. Laravel verlangt ihn für jeden POST-Endpunkt.

## 3. Möglichkeiten

| Option | Technik | Wirkung auf den Text |
|---|---|---|
| **A** Text anpassen (Vorschlag unten), Technik unverändert | keine | zwei technisch notwendige Cookies, erst beim Absenden |
| **B** Auf `XSRF-TOKEN` verzichten | Die Anwendung nutzt das Cookie nicht: Sie sendet den Schutzwert aus `/api/csrf-token` im Header. Das Abschalten wäre eine kleine Änderung mit Test. | nur noch **ein** Cookie, erst beim Absenden |
| **C** Gastformulare ohne Sitzung (CSRF-Schutz anders lösen, z. B. signierte Formularschlüssel) | größerer Umbau, eigene Sicherheitsprüfung | Der Text von A könnte weitgehend bleiben |

Empfehlung: **B und A zusammen.** Der Schutz bleibt, es gibt ein Cookie weniger und einen ehrlichen Text. C lohnt den Aufwand und das Risiko nicht.

## 4. Formulierungsvorschlag (Entwurf, zur Prüfung)

Ersetzt den ersten Absatz im Abschnitt „Cookies und vergleichbare Technologien“. Die anderen beiden Absätze (Schriften, kein Cookie-Hinweis) können bleiben.

Für Option **A**:

> Diese Website setzt **kein** Analyse- oder Tracking-Werkzeug ein und bindet keine Werbenetzwerke ein. Beim bloßen Aufrufen der öffentlichen Seiten wird kein Cookie gesetzt. Erst wenn Sie ein Formular absenden (Zimmersuche, Zimmerbuchung oder Tischreservierung) oder sich im internen Verwaltungsbereich anmelden, setzen wir zwei technisch notwendige Cookies: eine Sitzungskennung („alter-telegraf-session“) und ein Sicherheitsmerkmal („XSRF-TOKEN“). Sie schützen die Formulare vor missbräuchlicher Übermittlung durch fremde Websites und halten im Verwaltungsbereich die Anmeldung aufrecht. Beide Cookies enthalten keine Angaben zu Ihrer Person und laufen nach sieben Tagen ab. Zur Sitzung speichert unser Server Ihre IP-Adresse und die Kennung Ihres Browsers; diese Angaben werden mit Ablauf der Sitzung gelöscht.

Für Option **B** wird der dritte Satz zu:

> … setzen wir ein technisch notwendiges Cookie: eine Sitzungskennung („alter-telegraf-session“). Sie schützt die Formulare vor missbräuchlicher Übermittlung durch fremde Websites und hält im Verwaltungsbereich die Anmeldung aufrecht. Das Cookie enthält keine Angaben zu Ihrer Person und läuft nach sieben Tagen ab. …

Ergänzung, sobald die Stripe-Probe gezeigt hat, was Stripe.js setzt:

> Verlangt der gewählte Tarif eine Kreditkartengarantie, wird zur Eingabe der Karte ein Formular von Stripe geladen; Stripe kann dabei eigene, für die Betrugsabwehr notwendige Cookies setzen (siehe Abschnitt zu Stripe).

## 5. Was der Betreiber entscheiden muss

1. Option A, B oder C.
2. Den endgültigen Wortlaut, auch zu IP-Adresse und Browserkennung.
3. Soll die Sitzungslaufzeit für **Gäste** kürzer sein als 7 Tage, z. B. 2 Stunden? Technisch möglich: Die Laufzeit gilt dann für alle, auch für die Anmeldung, oder man trennt beides mit etwas Aufwand. Kürzer bedeutet weniger gespeicherte IP-Adressen.

Nach der Entscheidung wird der Text in Laravel eingesetzt. Der Seitenvergleich mit A wird für diesen Absatz dann als gewollte Abweichung geführt.
