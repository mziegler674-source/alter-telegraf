# Fortschritt – Laravel/MySQL-Migration Alter Telegraf

Stand: 22.11.2026 · Referenz: innerer Klon A @ `acb5aae` (= `origin/main`), Contract `81680afa`

## Statusdefinition

| Status | Bedeutung |
|---|---|
| OFFEN | noch nicht begonnen |
| IN ARBEIT | begonnen, nicht vollständig |
| IMPLEMENTIERT | Code vorhanden, **nicht** durch automatische Tests belegt |
| GETESTET | Code vorhanden **und** durch automatische Tests gegen `alter_telegraf_test_mysql` belegt |
| ABGENOMMEN | vom Betreiber geprüft und freigegeben – vergibt **nur** der Betreiber |

„GETESTET“ heißt immer: automatischer Test, kein Browser-Durchgang.

**Letzter vollständiger Testlauf (Abnahmelauf 22.11.2026, MySQL 8.4 im Docker-Container, Einzelheiten in [ABNAHMEBERICHT.md](ABNAHMEBERICHT.md)):**

- `php artisan test`: **305 Tests, 37.996 Zusicherungen, alle bestanden.**
  - Der Ganzzahl-Prozenttest prüft zusätzlich 5,3 Mio. Fälle ohne Einzel-Zusicherung.
- `tests/Browser/run.ps1`: **alle Browservergleiche bestanden**, dreimal in Folge.
  - Reservierungs-Widget gleich
  - Buchungsstrecke 72/72
  - Verwaltung Restaurant 38/38
  - Verwaltung Hotel 146/146
  - Responsive 15/15
  - Responsive gegen A: Laravel läuft bei keiner Breite über

- Zusätzlich mit Docker, nur lokal und mit künstlichen Daten:
  - `tests/Migration/run-e2e.ps1` (Datenübernahme mit PostgreSQL 17): bestanden
  - `tests/Migration/backup-restore.ps1`: bestanden

Frühere Läufe am 22.11.: 248 Tests (vor Etappe-4-Abschluss), 284 (`7e9105c`), 295 (`aa76007`), 299 (`cd90c87`).
Davor: 20.11. 106 Tests, 21.11. 198 Tests.

---

## Etappe 1 – Grundstruktur: ABGENOMMEN (Betreiber, 20.11.2026, „grundsätzlich abgenommen“)

| # | Baustein | Status |
|---|---|---|
| 1.1 | Laravel 13.43, PHP 8.4, Composer, Stripe-PHP-SDK 23.1 | ABGENOMMEN |
| 1.2 | Isolierte MySQL-Testdatenbank `alter_telegraf_test_mysql` | ABGENOMMEN |
| 1.3–1.4 | Datenbank-Schutz (Start, Artisan-Befehl, Verbindungsaufbau, `SELECT DATABASE()` je Test) | ABGENOMMEN |
| 1.5–1.9 | Schema: 34 Tabellen, 45 Fremdschlüssel, 17 CHECK-Constraints, DECIMAL, Kollation, UTC | ABGENOMMEN |
| 1.10 | 34 Eloquent-Models und 13 Enums. **Neu in Etappe 2:** jede Beziehung einzeln getestet | GETESTET (`RelationshipTest`, 8 Tests) |
| 1.11–1.18 | Anmeldung, Rate-Limit, Hash-Übernahme, Rollen, Abmeldung, Cookie-Flags, `admin:create`, Seeder ohne Konten | ABGENOMMEN |
| 1.19–1.23 | Blade-Grundgerüst, Designtokens, Asset-Build, Routing-Konzept, Doku | ABGENOMMEN |

**Entscheidungen des Betreibers (20.11.2026):**
- Kein Feld `active` für Konten. Rollen- und Anmeldelogik bleiben wie in A, keine Sperrfunktion ohne Freigabe.
- Die Sitzungsdauer bleibt bei 7 Tagen wie in A.

---

## Etappe 2 – Buchungskern: ABGENOMMEN (Betreiber, 20.11.2026, „grundsätzlich abgenommen“)

Die Statusangaben unten zeigen den technischen Nachweis. Die Abnahme durch den Betreiber gilt für die Etappe als Ganzes.

**Entscheidung des Betreibers (20.11.2026):** Die exakte Dezimalrechnung bleibt, es gibt keine Rückkehr zur Gleitkommaformel von A. Die Abweichung D1 bleibt dokumentiert. Zusage: Ganzzahlige Prozentsätze liefern exakt dieselben Ergebnisse wie A. Das belegt `PercentDeviationTest::ganzzahlige_prozentsaetze_liefern_exakt_dasselbe_wie_a`: alle Sätze 0–100 % gegen jeden Betrag bis 500 € und Stichproben bis 3.000 €, 5.333.608 Vergleiche, 0 Abweichungen.

### Wie die Übereinstimmung mit A belegt ist

1. **Vergleich mit den Originalfunktionen.** [`tests/Parity/generate.ps1`](../tests/Parity/generate.ps1) führt die **unveränderten TypeScript-Funktionen von A** mit Node aus. Das sind 4.409 Fälle mit festem Seed, gezielten Grenzfällen und Zufallsdaten. Die Ergebnisse von A werden gespeichert ([`tests/Fixtures/parity`](../tests/Fixtures/parity)).
2. **Strenger Vergleich.** [`tests/Unit/Parity`](../tests/Unit/Parity) vergleicht jede PHP-Ausgabe mit `assertSame`: 12 Tests, 42.001 Einzelvergleiche, 0 Abweichungen.
3. **Mutationsprobe.** Zwei absichtlich eingebaute Fehler (Kurtaxe-Satz 2027 um 1 Cent, umgekehrter Gleichstand bei Aktionen) wurden von den Tests erkannt.
4. **Abgesichert gegen falsche Quellen.** Der Generator bricht ab, wenn `lib/` von A nicht exakt `acb5aae` entspricht. Er berührt keine Datenbank, weil der Datenbankzugriff durch einen Platzhalter ersetzt ist, der abbricht.

### Funktionen

| # | Funktion (Quelle) | Status | Beleg |
|---|---|---|---|
| 2.1 | Verfügbarkeitsprüfung auf Ebene der physischen Zimmer (`allocation.ts`): Kategorie, Belegung, Bettart, Sperren, außer Betrieb | **GETESTET** | Vergleich mit A: 400 Lagen mit `availableForRequest`, `assignmentProblem` je Zimmer, `dayStatus`. Dazu `BookingFlowTest`. |
| 2.2 | Zimmerauswahl (Kategorie und Bettart, `availability.ts`), Zimmer 17/18 nie für 2 Personen | **GETESTET** | Vergleich mit A: 80 Angebotslagen. `suche_liefert_angebote_ohne_zimmernummern` |
| 2.3 | Preisberechnung: Grundpreis, Tagespreis mit Vorrang, nicht bepreiste Nacht schließt die Kategorie aus (`rate-calendar.ts`, `pricing.ts`) | **GETESTET** | Vergleich mit A: 301 Preislagen und 600 komplette Angebotspreise (`quoteOffer`). `suche_beachtet_kategorie_tagespreis…` |
| 2.4 | Kurtaxe: je Nacht, 2,50 € bzw. ab 2027 2,80 €, nur Erwachsene, nie rabattiert, genau einmal, je Satz eine Buchungszeile (`city-tax.ts`) | **GETESTET** | Vergleich mit A: 308 Fälle. `kurtaxe_ueber_den_jahreswechsel_je_satz_eine_zeile` |
| 2.5 | Tarife: STANDARD_OHNE_FRUEHSTUECK bzw. erster ROOM_ONLY, Frühstück je Person und Nacht | **GETESTET** | `BookingFlowTest`, Vergleich `quoteOffer` |
| 2.6 | Aktionen und Rabatte: genau eine Aktion, die günstigste gewinnt, Code gegen automatische Aktion, Langzeitrabatte (`promotions.ts`) | **GETESTET** | Vergleich mit A: 600 Lagen (Urteil, Rabatt, Auswahl, Code, Vorschau, Beschreibung) und 200 Eingabeprüfungen |
| 2.7 | Buchungserstellung (`booking-service.ts`): Zustimmungen, Preisvergleich, eingefrorene Stornobedingungen, Zustimmungsnachweis, Wiederholungserkennung, alle Positionen | **GETESTET** | `BookingFlowTest` (12 Tests). Zustimmungsnachweis im Vergleich mit A (60 Fälle) |
| 2.8 | **Doppelbuchungsschutz** | **GETESTET** | `ConcurrentBookingTest` (9 Tests, echte Parallelprozesse) und Gegenprobe ohne Sperre. Siehe [BOOKING_CONCURRENCY.md](BOOKING_CONCURRENCY.md) |
| 2.9 | Rollback bei Fehler | **GETESTET** | `fehler_waehrend_der_buchung_rollt_alles_zurueck`, `rollback_einer_fremden_transaktion_gibt_das_zimmer_frei` |
| 2.10 | Stornierung (Status, Zeitpunkt, Zimmer wieder frei) | **GETESTET** | `CancellationAndNoShowTest` |
| 2.11 | Stornierungsgebühren aus dem eingefrorenen Schnappschuss, Basis PERCENT_OF_TOTAL / FIRST_NIGHT / FIXED_AMOUNT, Vorschau, Gasttexte (`cancellation.ts`, `chargeDecision`) | **GETESTET** | Vergleich mit A: 700 Fälle. `stornogebuehr_nach_frist…`, `spaetere_aenderung_der_richtlinie…`, `erste_nacht_kommt_aus…` |
| 2.12 | No-Show-Regeln: nur aus PENDING/CONFIRMED, Gebühr = `no_show_fee_percent` des Gesamtbetrags, **keine** automatische Belastung | **GETESTET** | `nichtanreise_nur_aus_offen_oder_bestaetigt`, Vergleich mit A |
| 2.13 | Gastangaben prüfen und bereinigen (`guest-validation.ts`, `countries.ts`) | **GETESTET** | Vergleich mit A: 700 Fälle (öffentliche und betriebliche Pflichtfelder) |
| 2.14 | Suchanfrage prüfen (`parseStayQuery`) | **GETESTET** | Vergleich mit A: 200 Fälle, dazu `StayQueryTest` |
| 2.15 | Missbrauchsgrenzen der Buchung (8 je Aufrufer, 5 je E-Mail in 15 min) | **GETESTET** (je E-Mail) / IMPLEMENTIERT (je Aufrufer) | `missbrauchsgrenze_je_adresse`. Die Grenze je Aufrufer ist nicht einzeln getestet. |
| 2.16 | Endpunkte `POST /api/hotel/verfuegbarkeit` und `/api/hotel/buchung`, Antwortformat wie in A | **GETESTET** | `BookingFlowTest` über HTTP |
| 2.17 | Seeder der Hausstruktur aus `seed-hotel.mjs` (nur Testdatenbank) | **GETESTET** | wird von allen Buchungstests genutzt |

### Noch offen im Buchungsumfeld

| Funktion | Status | Etappe |
|---|---|---|
| Kartengarantie (SetupIntent, Prüfung beim Anbieter). Ohne Anbieter gilt weiter: Verlangt ein Tarif eine Karte, entsteht keine Buchung (503). | GETESTET mit Testanbieter. Echtes Stripe-Testkonto BLOCKIERT (Schlüssel fehlen). | 5 |
| Belastung von Stornogebühr und No-Show, Freigabe der Karte | GETESTET mit Testanbieter | 5 |
| Erfassung durch den Betrieb (`operator-booking.ts`, gleiche Sperre) | GETESTET (`HotelBookingsApiTest`, Browser) | 4 |
| Zimmer zuweisen, Bestätigen über die Admin-Oberfläche | GETESTET | 4 |
| Preiskalender bearbeiten (`planPriceChange`) | GETESTET (`AdminLogicParityTest`, Browser 60/60) | 4 |
| Bestätigungsmail nach der Buchung | GETESTET (`MailServiceTest`, `MailParityTest`) | 8 |
| Verfügbarkeitsmeldung an den Vertriebskanal | GETESTET mit Mock-Kanal (`ChannelSyncTest`) | 7 |
| Buchungsstrecke als Blade-Seite `/hotel/buchen` | GETESTET (Etappe 3) | 3 |

### Abweichungen gegenüber A

| # | Thema | A | Laravel | Wirkung | Freigabe nötig? |
|---|---|---|---|---|---|
| D1 | **Prozentanteile** (Rabatt, Stornogebühr, No-Show) | Gleitkomma: `Math.round(cents * prozent / 100)` | **exakt** in ganzen Cent, Rundung wie `Math.round` | Vollständige Suche: 228,9 Mio. Kombinationen, **3.563 Abweichungen (0,0016 %)**, jede **genau 1 Cent zugunsten der korrekten Rundung**, z. B. 0,35 % von 110,00 € = 0,385 € → 0,39 € (A: 0,38 €). **Bei ganzzahligen Sätzen (10/15/20/100 %, wie heute gepflegt): keine einzige** (5.333.608 Vergleiche). In 3.173 Zufallsfällen der Fixtures trat keine auf. | **Entschieden 20.11.2026:** exakt beibehalten. |
| D2 | Ungültiges Kalenderdatum (z. B. 30.02.) | wird zuerst angenommen, später 500 (Temporal) | 400 „Die Datumsangaben sind ungültig.“ | Statt eines Serverfehlers kommt eine verständliche Meldung, keine neue Geschäftsregel | nein, Fehlerbehandlung |
| D3 | Sperre | schreibt `hotel.updatedAt` | `SELECT … FOR UPDATE` | gleiche Serialisierung, `hotels.updated_at` bleibt unverändert | nein |
| D4 | Wiederholung der Buchungsnummer | jede Fehlerart. Wirkt in PostgreSQL nicht, weil die Transaktion abbricht. | nur bei Unique-Verletzung, wirkt in MySQL | andere Fehler brechen sofort ab | nein |
| D5 | Login- und Buchungszähler | je Server-Instanz im Speicher | global im Cache (Datenbank) | strenger | nein |
| D6 | Reihenfolge der gleich lautenden Aktionscodes (`Sommer` und `SOMMER` als zwei Aktionen) | Reihenfolge der Datenbank, nicht festgelegt | nach `id` | bestimmt, welche bei gleichem normierten Code geprüft wird | nein |

### Aus A übernommene Eigenheiten (nicht geändert, zur Kenntnis)

- **Wiederholte Anfrage beim letzten Zimmer** ergibt 409 statt der bestehenden Buchung, weil die Verfügbarkeit vor der Wiederholung geprüft wird. Eine Doppelbuchung entsteht nicht. Siehe [BOOKING_CONCURRENCY.md](BOOKING_CONCURRENCY.md), §5.
- **Doppelzimmer mit Schlafsofa für 2 Personen** wird nicht angeboten, weil im Seed nur Preise für 3 und 4 Personen hinterlegt sind. Das entspricht dem Verhalten von A.
- **E1 – Stornovorschau in der Buchungsliste der Verwaltung:** A rechnet dort mit dem Gesamtbetrag als „erste Nacht“ (`app/api/admin/hotel/buchungen/route.ts`). Die Abrechnung selbst nimmt korrekt die eingefrorene erste Nacht.
  - **Entschieden 22.11.2026:** Das Verhalten von A bleibt vorerst. Die Berechnung wird nicht eigenständig geändert.
  - Laravel übernimmt die Vorschau unverändert (`BookingsController`, Feld `cancellationToday`).
  - Wirkung: Nur bei der Grundlage FIRST_NIGHT nennt die Vorschau einen zu hohen Betrag. Belastet wird immer der Betrag aus dem eingefrorenen Schnappschuss.

### Sicherheitsrisiken und offene Punkte

| Risiko | Bewertung | Maßnahme |
|---|---|---|
| **IP hinter dem Proxy des Hosters:** Ohne konfigurierte vertrauenswürdige Proxys sieht Laravel die Proxy-IP. Dann teilen sich **alle** Gäste die Grenze „8 Buchungen je Aufrufer in 15 min“. | hoch für den Betrieb, vor dem Go-live zu lösen | Etappe 11: `trustProxies` passend zum Hoster. A verließ sich ungeprüft auf `X-Forwarded-For`, das fälschbar ist. |
| JSON-Endpunkte verlangen ein CSRF-Token | gewollt (Schutz) | erledigt in Etappe 3: Token wird erst beim ersten Absenden über `GET /api/csrf-token` geholt (`resources/js/http.js`), bei 419 einmal neu |
| Kartengarantie noch nicht übertragen | sicher: Bei verlangter Karte gibt es keine Buchung | Etappe 5 |
| Alle Buchungen des Hauses laufen nacheinander (eine Sperre) | bei 17 Zimmern unkritisch, eine Buchung dauert Millisekunden | beobachten |
| Paritäts-Fixtures (8 MB) im Repository | kein Geheimnis, nur künstliche Daten | – |

---

## Etappe 3 – Öffentliche Website und Buchungsstrecke: GETESTET (Abnahme durch den Betreiber offen)

**Entscheidung des Betreibers (22.11.2026):** Die technische Fertigstellung ist dokumentiert. Die endgültige Abnahme folgt nach dem vollständigen Regressionstest.

### Wie die Übereinstimmung mit A belegt ist

1. **Statischer Seitenvergleich** (`tests/Feature/Web/PageParityTest.php`): Die ORIGINAL-Seiten von A werden mit React gerendert (`tests/Parity/node/render-pages.mjs`, Daten aus derselben Testdatenbank). Verglichen werden je Seite sichtbarer Text (Leerraum wie `innerText`), Klassen jedes Elements, alle Verweise, Titel, Beschreibung, Canonical und robots. **14 Seiten, 56 Vergleiche, alle gleich.** Die Gegenprobe ist bestanden: Ein eingebautes Zeichen und eine geänderte Klasse wurden erkannt.
2. **Browservergleich in Chrome** (`tests/Browser/`, ohne Zusatzpakete über das DevTools-Protokoll): A's Original-Komponenten (React) und die Laravel-Seite laufen nebeneinander im selben Browser mit denselben Eingaben. Nach jedem Schritt werden sichtbarer Text, Elemente, Klassen und Zustände (disabled, checked, Werte, aria-*, open) verglichen.
   - Reservierungs-Widget: 20 Schritte, gleich (`reservation-widget.mjs`).
   - Buchungsstrecke: **72 Prüfungen in 3 Durchgängen, gleich** (`booking-flow.mjs`). A läuft dabei über einen Proxy (`a-server.mjs`) gegen **denselben Laravel-Server und dieselbe Testdatenbank**, die Preise kommen also für beide aus derselben Quelle.
3. **Responsive** (`responsive.mjs`, `responsive-vs-a.mjs`): 14 Seiten × 320/375/768/1280 px, mobiles Menü, Buchungsstrecke bei 320 px. Jedes gefundene Überlaufen ist **pixelgenau gleich wie in A** (siehe L1). Bildschirmfotos liegen unter `storage/framework/testing/browser/screens/`.

### Funktionen

| Funktion | Status | Nachweis |
|---|---|---|
| Startseite, Hotel (Zimmer, Detaildialog, Galerie), Frühstück (Slideshow, Galerie) | GETESTET | Seitenvergleich |
| Restaurant (Tagesmenü Di–So, 7 Kartenkacheln, Gastgarten, Kontakt, Google-Karte erst nach Klick) | GETESTET | Seitenvergleich + Browser (keine Anfrage an Google vor dem Klick) |
| Speisekarte, Gassenverkauf, Karten-PDF `/karten/{slug}` (404-Texte wie A) | GETESTET | Seitenvergleich, SeoAndFilesTest |
| Impressum, Datenschutz, AGB, Stornobedingungen (aus der Datenbank), Kontakt – Texte wörtlich | GETESTET | Seitenvergleich |
| 404-Seite, robots.txt (byte-genau), sitemap.xml (bis auf lastmod) | GETESTET | Seitenvergleich, SeoAndFilesTest |
| Tischreservierung: Widget (5 Schritte) und `POST /api/reservations` (Prüfungen, Meldungen, 8/Aufrufer und 4/Adresse in 10 min) | GETESTET | ReservationTest (27), Browser |
| Buchungsstrecke `/hotel/buchen` (5 Schritte): Suche, Frühstück, Zimmerkarten und Detaildialog, Bettwahl, Gastdaten mit Feldfehlern, Aktionscode, Preisübersicht mit Kurtaxe und Rabatt, Stornovorschau, AGB/Datenschutz, Absenden, Bestätigung | GETESTET | Browser (72), Feature-Tests Etappe 2 |
| Preisänderung zwischen Übersicht und Absenden → Hinweis, **keine Buchung** | GETESTET | Browser + Testdatenbank |
| Wiederholungserkennung (gleiche Anfrage → „bestand bereits“) | GETESTET | Browser hat sie ausgelöst, Feature-Tests Etappe 2 |
| Kartengarantie: Hinweisblock und Meldung „derzeit nicht verfügbar“, Absenden ohne Karte → **keine Buchung** | GETESTET | Browser, CardSetupTest, BookingFlowTest |
| Kein Cookie auf öffentlichen Seiten, Sitzung erst beim Absenden eines Formulars | GETESTET | PublicPagesTest, Browser |
| CSRF auf allen POST-Endpunkten | GETESTET | ReservationTest (419 ohne Token, 201 mit), LoginTest |

### Abweichungen gegenüber A (Etappe 3)

| # | Thema | A | Laravel | Freigabe nötig? |
|---|---|---|---|---|
| D7 | CSRF-Token | keins | Pflicht bei allen POST, Token per `GET /api/csrf-token` erst beim Absenden | nein, Schutz |
| D8 | Cookie | keins auf öffentlichen Seiten (auch beim Absenden nicht) | keins beim Ansehen; **Sitzungscookie ab dem ersten Absenden** (Suche, Buchung, Reservierung) | **ja, Datenschutzerklärung**: Der Satz „Für Gäste der öffentlichen Seiten wird kein Cookie gesetzt.“ stimmt dann nur noch für das reine Ansehen. Den Rechtstext ändere ich nicht selbst. |
| D9 | Reservierung: „heute“ | Uhr des Servers (Vercel: UTC) | Kalendertag in Graz | nein |
| D10 | Reservierung: ungültiges Datum (30.02.) | später 500 | 400 mit der Datumsmeldung | nein (wie D2) |
| D11 | Buchung: Feldfehler des Servers (`details.fieldErrors`) | nur Sammelmeldung oben | zusätzlich direkt am Feld, Rücksprung zu „Ihre Daten“ (Auftrag 5.5) | nein |
| D12 | Netzfehler bei Suche/Buchung | unbehandelt (Knopf bleibt „läuft“) | Meldung „Die Suche ist fehlgeschlagen.“ bzw. „… konnte nicht abgeschlossen werden.“ | nein |
| D13 | Seitenvergleich Canonical/og:url | Unterseiten erben „/“ | korrekte Adresse je Seite | nein |

### Aus A übernommene Eigenheiten (zur Entscheidung)

| # | Eigenheit | Wirkung |
|---|---|---|
| R1 | Reservierung: Das Formular bietet Montags-Feiertage an (Text: „An gesetzlichen Feiertagen ist eine Reservierung auch montags möglich.“), der **Server lehnt jeden Montag ab**. | Gäste sehen am Ostermontag eine Fehlermeldung. Angleichen wäre eine Geschäftsregel → **Entscheidung des Betriebs**. |
| U1 | Buchung: „Anwenden“/„Entfernen“ beim Aktionscode führt zurück zu Schritt 2 (Zimmerwahl, Auswahl bleibt). | Ein Klick mehr für den Gast. Unverändert übernommen. |
| L1 | Waagrechtes Überlaufen, **identisch in A**: Navigation bei 768 px (21–51 px), lange Wörter auf AGB/Datenschutz/Stornobedingungen bei 320 px (15–62 px), Gassenverkauf 2 px. | Leichtes seitliches Wischen auf Tablet bzw. kleinem Smartphone. **Entschieden 22.11.2026:** gezielt korrigieren. **Behoben 22.11.**, siehe „Weitere Korrekturen vom 22.11.2026“. |
| L2 | Ohne JavaScript bleiben Reservierungs-Widget und Buchungsstrecke leer (in A sichtbar, aber nicht bedienbar). | Beide Formulare brauchen in A wie in Laravel JavaScript. |

### Neue Dateien (Auswahl)

`routes/public.php` (Seiten ohne Sitzung), `resources/views/public/**`, `resources/views/components/**`, `resources/js/{http,reservation,booking,money,guest-validation,fruehstueck}.js`, `app/Http/Controllers/Web/*`, `app/Http/Controllers/Restaurant/ReservationController.php`, `app/Http/Controllers/Hotel/CardSetupController.php`, `app/Domain/Restaurant/ReservationRules.php`, `app/Services/Hotel/RoomPresentationService.php`, `tests/Browser/*`, `tests/Feature/Web/*`, `tests/Feature/Restaurant/*`.

---

## Etappe 4 – Verwaltung (Restaurant und Hotel): GETESTET (22.11.2026)

Die geplante Etappe 6 (Hotel-Verwaltung) ist hier enthalten.

### Wie die Übereinstimmung mit A belegt ist

1. **Endpunkte:** Die JSON-Endpunkte `/api/admin/...` sind 1:1 übertragen: gleiche Pfade, Methoden, Statuscodes und Meldungen. Jeder Bereich hat PHPUnit-Tests gegen die Testdatenbank.
2. **Browservergleich:** A's ORIGINAL-Seiten (React, über `a-server.mjs` gegen dieselbe Laravel-API und dieselbe Testdatenbank) und die Blade-Seiten führen dasselbe Szenario aus. Nach jedem Schritt werden sichtbarer Text, Elemente, Klassen und Zustände verglichen.
   - Server-Seiten von A (Übersicht `/admin/hotel`) werden mit Zeilen aus der Testdatenbank vorgerendert (`buildServerPage`).
3. **Gegenproben:** Absichtlich eingebaute Fehler in Kalender und Übersicht wurden erkannt.

### Funktionen

| Bereich | Seite / API | PHPUnit | Browser | Status |
|---|---|---|---|---|
| Verwaltung Start | `/admin` | `AccessControlTest` | 38 Prüfungen Restaurant gesamt | GETESTET |
| Reservierungen (Liste, Status, erneut senden, löschen) | `/admin/reservations`, `/api/admin/reservations` | `RestaurantAdminApiTest` (11 Tests, gesamt Restaurant) | ebenda | GETESTET |
| Tagesmenü, Vorlagen | `/admin/tagesmenue`, `/api/admin/tagesmenue`, `/menue-vorlagen` | ebenda | ebenda | GETESTET |
| Speisekarte, Gassenverkauf | `/admin/gassenverkauf[/gerichte]`, `/api/admin/speisekarte` | ebenda | ebenda | GETESTET |
| Karten-PDFs (≤ 4 MB) | `/admin/karten`, `/api/admin/karten` | ebenda | ebenda | GETESTET |
| Hotel: Übersicht | `/admin/hotel` | `AccessControlTest`, `HotelWithoutMasterDataTest` | 3/3 | GETESTET |
| Hotel: Einstellungen | `/admin/hotel/einstellungen` | `HotelMasterDataApiTest` | 40/40 Stammdaten gesamt | GETESTET |
| Hotel: Zimmerarten, Bilder (≤ 6 MB, JPEG/PNG/WebP) | `/admin/hotel/zimmerarten[/bilder]` | ebenda | ebenda | GETESTET |
| Hotel: Zimmer | `/admin/hotel/zimmer` | ebenda | ebenda | GETESTET |
| Hotel: Ausstattung, Zuordnung | `/admin/hotel/ausstattung` | ebenda | ebenda | GETESTET |
| Hotel: Preise | `/admin/hotel/preise` | `AdminLogicParityTest` | 60/60 mit Preiskalender | GETESTET |
| Hotel: Preiskalender | `/admin/hotel/preiskalender` | `AdminLogicParityTest` | ebenda | GETESTET |
| Hotel: Stornobedingungen | `/admin/hotel/stornobedingungen` | Etappe 2 | 11/11 | GETESTET |
| Hotel: Promotions mit Vorschau | `/admin/hotel/promotions` | Etappe 2 | 13/13 | GETESTET |
| Hotel: Buchungen (Liste, Detail, Erfassung, Zimmer, Storno, No-Show, Belastung, Freigabe) | `/admin/hotel/buchungen` | `HotelBookingsApiTest` (7) | 17/17 | GETESTET |
| Hotel: Gäste (Kennzahlen, Suche, Dubletten, Stammdaten) | `/admin/hotel/gaeste` | `HotelGuestsApiTest` (11) | 13/13 | GETESTET |
| Hotel: Kalender, Zimmersperren | `/admin/hotel/kalender` | `HotelCalendarApiTest` (8) | 24/24 | GETESTET |
| Hotel: Kanäle (Zustand, Aufgaben, Zuordnungen, Aufträge) | `/admin/hotel/kanaele` | `HotelChannelsApiTest` (9) | 12/12 | GETESTET |

### Abweichungen gegenüber A (Etappe 4)

| # | Thema | A | Laravel | Freigabe nötig? |
|---|---|---|---|---|
| D14 | 500er-Antworten der Admin-APIs | geben teils `error.message` aus | fester Ersatztext, Einzelheiten nur im Protokoll | nein, Schutz vor Preisgabe von Interna |

Hinweis H1: A's Kanalseite nennt „.env.local“ als Ort der Kanal-Konfiguration, in Laravel ist es `.env`. Seit Etappe 11 angepasst und im Browsertest gezielt normalisiert.

## Etappe 5 – Kartengarantie (Stripe, Testmodus): GETESTET mit Testanbieter

| Funktion | Status | Nachweis |
|---|---|---|
| SetupIntent, nur Hinterlegung, keine Zahlung | GETESTET (Testanbieter) | `StripeProviderTest` (simulierter HTTP-Client des Stripe-SDK), `CardSetupTest` |
| Prüfung der Karte vor der Buchung, keine Wiederverwendung | GETESTET (Testanbieter) | `CardSetupTest::buchung_mit_gepruefter_karte` |
| Belastung Storno und No-Show (bestätigter Betrag, Idempotenzschlüssel), Freigabe | GETESTET (Testanbieter) | `StripeProviderTest`, `HotelBookingsApiTest` |
| Webhook mit Signatur, jedes Ereignis genau einmal | GETESTET | `CardSetupTest::webhook_prueft_signatur…` |
| `sk_live_` ohne `STRIPE_ALLOW_LIVE` abgewiesen | GETESTET | `CardSetupTest::live_schluessel_wird_abgewiesen` |
| Probe gegen das echte Stripe-**Test**konto | **BLOCKIERT** | Es fehlen `sk_test_`, `pk_test_` und `whsec_` (Entscheidung 22.11.: bis dahin nur Testanbieter) |

## Etappe 7 – Vertriebskanal: GETESTET mit Mock-Kanal

| Funktion | Status | Nachweis |
|---|---|---|
| Manueller Abgleich (Aufgaben ohne Kanal, Zahlen fürs Extranet) | GETESTET | `ChannelSyncTest`, `HotelChannelsApiTest` |
| Ausgehende Verfügbarkeit, Wiederholung mit Backoff | GETESTET (Mock) | `ChannelSyncTest` |
| Eingehende Buchungen per Webhook (Signatur, Idempotenz, Storno, Überbuchung) | GETESTET (Mock) | `ChannelSyncTest` |
| Geplanter Lauf (`channel:run`, täglich 04:00 UTC), `GET /api/cron/channel` mit `CRON_SECRET` | GETESTET | `ChannelSyncTest` |
| Verwaltung `/admin/hotel/kanaele` | GETESTET | Etappe 4 |
| Echter Kanal (Booking.com o. ä.) | **BLOCKIERT** | A hat keine Anbindung (nur „mock“). Siehe `docs/booking-com-integration.md` der Quelle. |

## Etappe 8 – E-Mail: GETESTET

| Funktion | Status | Nachweis |
|---|---|---|
| Vorlagen und Layout byte-gleich mit A | GETESTET | `MailParityTest`, Fixture `mail.json` |
| Buchungsbestätigung, Reservierung (Gast und Betrieb) | GETESTET | `MailServiceTest` |
| Versandprotokoll SENT/FAILED/SKIPPED, ohne Mailtext, Zugangsdaten geschwärzt | GETESTET | `MailServiceTest` |
| Ohne SMTP: nichts versenden, SKIPPED mit fehlenden Namen | GETESTET | `MailServiceTest` |
| STARTTLS erzwingen wie A (`requireTLS`) | GETESTET | Etappe 9, `SecurityHardeningTest` |

## Etappe 9 – Sicherheit: GETESTET (22.11.2026)

| Funktion | Status | Nachweis |
|---|---|---|
| Sicherheitsheader für jede Antwort (Seiten, JSON, Dateien, Fehler): `nosniff`, `Referrer-Policy`, `X-Frame-Options SAMEORIGIN`, CSP nur `frame-ancestors`/`base-uri`/`object-src`, `Permissions-Policy`. `X-Powered-By` entfernt. | GETESTET | `SecurityHardeningTest` |
| HSTS nur über HTTPS in Produktion, ohne `includeSubDomains`/`preload` (Subdomains entscheidet der Betrieb) | GETESTET | `SecurityHardeningTest` |
| Keine Script-CSP: Alpine (Standard-Build) wertet Ausdrücke mit `new Function` aus. Eine strenge CSP würde alle Formulare abschalten. | bewusst | – |
| Fehlerseiten 404 und 500 ohne Interna. API-500 mit festem Text (D14). | GETESTET | `SecurityHardeningTest`, `PageParityTest` |
| Sitzungscookie: in Produktion **immer** `Secure`, unabhängig von `.env` (wie A). HttpOnly, SameSite=Lax, 7 Tage, verschlüsselt. | GETESTET | `SecurityHardeningTest` |
| STARTTLS-Pflicht wie A (`requireTLS: !secure`). Ausnahme nur für einen lokalen Testserver. Zeitlimit 25 s wie A. | GETESTET | `SecurityHardeningTest` |
| Sicherheitsreview aller Routen: Jede Admin-API liefert ohne Anmeldung 401, die Hotel-API für Mitarbeiter 403, die Seiten leiten auf `/login` bzw. `/admin`. Öffentliche Routen stehen in einer festen Liste, eine neue ungeschützte Route lässt den Test scheitern. | GETESTET | `RouteProtectionTest` |
| Dateiauslieferung `storage/{path}` (GET/PUT, Laravel-Standard) abgeschaltet. Sie wurde nicht genutzt. | GETESTET | `RouteProtectionTest` |
| Upload-Prüfung am Inhalt: PDF (`%PDF-`, ≤ 4 MB), Bilder (JPEG/PNG/WebP-Signatur, ≤ 6 MB). Auslieferung mit `nosniff`. | GETESTET | `RestaurantAdminApiTest`, `HotelMasterDataApiTest` |
| Log-Hygiene: Zugangsdaten in Mail- und Kanalfehlern geschwärzt, keine Passwörter/Kartendaten in Fehlerprotokollen | GETESTET | `MailServiceTest`, `ChannelSyncTest` |
| Hinweis für den Betrieb: `MAIL_MAILER=log` schreibt Mailtexte mit Gastdaten ins Protokoll. Das ist in Produktion nicht zulässig. | Checkliste Etappe 11 | – |

## Weitere Korrekturen vom 22.11.2026

| # | Thema | Status | Nachweis |
|---|---|---|---|
| L1 | Waagrechtes Überlaufen behoben (Entscheidung 22.11.). Navigation `gap-4 lg:gap-7` (ab `lg` wie A). Rechtsseiten `break-words hyphens-auto`. „Wirtshaus&shy;küche“ mit bedingter Trennung. | GETESTET | `responsive-vs-a.mjs` verlangt jetzt **0 px** bei 320/375/768/1280 px (zusätzlich 800–1100 px gemessen). `PageParity::APPROVED_CLASS_CHANGES` lässt genau diese zwei Klassenänderungen zu. |
| B13 | Weiterleitungen aus `next.config.ts` (bei der Übertragung zunächst übersehen): `/restaurant/gaesteverkauf` und `/admin/gaesteverkauf` mit **308** wie Next.js, Query bleibt, vor jeder Anmeldeprüfung | GETESTET | `LegacyRedirectTest` |

## Etappe 10 – Datenübernahme: vorbereitet und GETESTET mit künstlichen Daten, NICHT ausgeführt

Ablauf, Freigaben und Grenzen: [DATENUEBERNAHME.md](DATENUEBERNAHME.md).

| Funktion | Status | Nachweis |
|---|---|---|
| Export aus PostgreSQL, nur lesend (`READ ONLY`), Zeitpunkte mit Mikrosekunden, Geld exakt, Binärdaten base64, Contract-Marker, Prüfwerte | GETESTET gegen PostgreSQL 17 mit A's Schema | `tests/Migration/run-e2e.ps1` |
| Import: Trockenlauf als Standard, nur in leere Tabellen, eine Transaktion, IDs bleiben, Textlängen vorab geprüft, Rollback bei jeder Abweichung | GETESTET | `DataImportTest` (4 Tests), Gegenproben |
| Abgleich zeilen- und feldgenau | GETESTET | `DataImportTest`, `run-e2e.ps1` (gegen Export **und** ursprünglichen Bestand) |
| Übernahme echter Daten | **nicht ausgeführt**. Braucht Freigabe: welche Kopie, wer exportiert, Zeitpunkt. | – |

## Etappe 11 – Hosting und Deployment: vorbereitet und GETESTET, NICHT deployt

Anleitung, Anforderungen und Go-live-Checkliste: [HOSTING.md](HOSTING.md).

| Funktion | Status | Nachweis |
|---|---|---|
| Vertrauenswürdige Proxys (`TRUSTED_PROXIES`, `config/trustedproxy.php`, config:cache-fest). Gefälschte `X-Forwarded-*` fremder Absender werden ignoriert. | GETESTET | `OperationsReadinessTest` (4 Tests), zusätzlich mit echtem HTTP-Server (`artisan serve`, 3 Fälle über `Location`) |
| Betriebsprüfung `php artisan betrieb:pruefen` (nur lesend, keine Geheimnisse in der Ausgabe): Anwendung, PHP und Erweiterungen, MySQL (Version, Kollation, `max_allowed_packet`, Zeitzone), Mail (kein `log`, STARTTLS), Stripe (Modus, Live-Freigabe, Webhook), Kanal, Cron, Dateien | GETESTET | `OperationsReadinessTest` |
| Vorlage `.env.production.example` ohne Werte | vorhanden | – |
| Deployment-Paket `scripts/build-release.ps1` aus einem Commit (`git archive`), `composer --no-dev`, mit Selbstprüfung und SHA-256. Lädt nichts hoch. | GETESTET | Probelauf gegen `b7b2bad`: 15,1 MB, ohne `.env`/Tests/Entwicklungspakete, Startprobe erfolgreich (SESSION_STATE.md) |
| Cron `schedule:run` (Kanal-Lauf 04:00 UTC) | GETESTET | `ChannelSyncTest` |
| Sicherung und Wiederherstellung (`mysqldump --single-transaction --hex-blob`) | GETESTET | `tests/Migration/backup-restore.ps1`: Testdatenbank verworfen (0 Tabellen), eingespielt, feldgenauer Abgleich inklusive Binärdaten, Kollation erhalten |
| H1: Hinweis „.env“ statt „.env.local“ auf der Kanalseite | GETESTET | Browser 12/12 (gezielt normalisiert) |
| Deployment, DNS, Go-live | **nicht ausgeführt**. Freigaben nötig, siehe HOSTING.md, Abschnitt 8. | – |

## Offene Entscheidungen des Betreibers

| # | Thema | Stand |
|---|---|---|
| D8 | Datenschutzerklärung: Cookies ab dem ersten Absenden. Gemessen: **zwei** Cookies (`alter-telegraf-session`, `XSRF-TOKEN`, je 7 Tage), dazu IP-Adresse und Browserkennung in `sessions`. | zur Entscheidung, Optionen und Formulierungsvorschlag: [entscheidungen/D8_COOKIES.md](entscheidungen/D8_COOKIES.md). Rechtstext unverändert. |
| R1 | Reservierung an Feiertagen am Montag. Vorläufige Vorgabe 22.11.: an Feiertagen ermöglichen, sofern geöffnet. | zur Entscheidung, betroffene Stellen und Auswirkungen: [entscheidungen/R1_FEIERTAGE.md](entscheidungen/R1_FEIERTAGE.md). Nichts geändert. |
| – | Vertriebskanal (keine zusätzliche Integration, Vorgabe 22.11.) | Entscheidungsgrundlage: [entscheidungen/VERTRIEBSKANAL.md](entscheidungen/VERTRIEBSKANAL.md) |
| – | Staging-Umgebung | Voraussetzungen und Lücken S1–S5: [STAGING.md](STAGING.md) |
| – | Stripe-Testschlüssel für die Probe gegen das echte Testkonto | offen |
| – | Prüfung des Produktionsmarkers, Datenkopie für Etappe 10 | offen |
| – | Abnahme von Etappe 3 (nach dem Regressionstest) und Etappe 4 | offen |
| – | Push, Deployment, DNS, Go-live | nicht freigegeben |

Entschieden am 22.11.2026: L1 korrigieren · Stornovorschau (E1) bleibt wie A · lokale Commits abgeschlossener Etappen erlaubt (kein Push) · Stripe bis zur Übergabe der Testschlüssel nur mit Testanbieter · Produktion unangetastet.

## Optionale Erweiterungen aus B – nicht im Pflichtumfang

Audit-Log, Preis-Schnappschuss, zentrale `quote.ts` aus B, Gästesuche/Dublettenerkennung, GuestPicker, PriceEditor: nur dokumentiert, nicht übernommen. Die Preisberechnung einschließlich Kurtaxe folgt ausschließlich A.

## Abnahmeprüfung vom 22.11.2026

Ergebnisse, Befunde F1–F5 und Listen für die Abnahme: [ABNAHMEBERICHT.md](ABNAHMEBERICHT.md).

- **F1 behoben:** `datenuebernahme:import` verlangt in Produktion jetzt `DB_PRODUCTION_RELEASE` (`DatabaseGuard`, `DatabaseGuardTest`).
- **Testwerkzeug (F6–F8):**
  - Der Browservergleich wartet auf die Initialisierung der Seite und verlangt drei gleiche Snapshots. Ein Zeitrennen hatte 3 von 146 Prüfungen als Zwischenstand verglichen, die Anwendung war nicht betroffen.
  - `run.ps1` räumt die `php -S`-Prozesse auf und sperrt parallele Läufe.
  - CDP-Aufrufe haben ein Zeitlimit.
  - Danach drei Läufe in Folge vollständig grün.

## Verbindliche Datenhaltung (Entscheidung des Betreibers, 22.11.2026)

Datenbanken bleiben bei jedem Update erhalten. Nur `alter_telegraf_test_mysql` ist rücksetzbar. Regeln, Durchsetzung und Ablauf: [DATENHALTUNG.md](DATENHALTUNG.md).

| Funktion | Status | Nachweis |
|---|---|---|
| `DatabaseGuard` neu: Rücksetzbefehle nur auf der Testdatenbank, auf dauerhaften Datenbanken nie (auch nicht mit Freigabe), `migrate` nur über `betrieb:migrieren`, Staging-Modus, persönliche Datenbank `alter_telegraf_local` | GETESTET | `DatabaseGuardTest` (18), Probe am echten Befehl |
| `betrieb:migrieren`: pretend-Prüfung jeder offenen Migration, nicht additive nur mit Eintrag, geprüfte und frische Sicherung, Zeilenverlust-Erkennung | GETESTET | `SafeMigrationTest` (7) |
| `betrieb:sichern` / `betrieb:sicherung-pruefen`: stimmiger Stand, SHA-256 je Tabelle, Wiederherstellungsprobe in `*_restore_check`, keine Löschbefehle in der Sicherung | GETESTET | `DatabaseBackupTest` (5) |
| Exporter: Abbruch bei unbekannter oder fehlender Tabelle der Quelle | GETESTET | `run-e2e.ps1` |
| Skripte und Composer-Hooks ohne direktes `migrate` | erledigt | DATENHALTUNG.md, Abschnitt 4 |
| `betrieb:pruefen`: Staging, Probedatenbank, Upload-Grenzen (S5) | GETESTET | `OperationsReadinessTest` |
| Persönliche Datenbank `alter_telegraf_local` angelegt, Schema per `betrieb:migrieren` (41 Tabellen, ohne Konten) | erledigt | – |

Gefunden und behoben: Carbon 3 rechnet `diffInMinutes` vorzeichenbehaftet. Die Altersprüfung der Sicherung hätte sonst jede alte Sicherung akzeptiert. `SafeMigrationTest` hat das erkannt.
