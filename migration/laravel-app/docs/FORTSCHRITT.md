# Fortschritt – Laravel/MySQL-Migration Alter Telegraf

Stand: 20.11.2026 · Referenz: innerer Klon A @ `acb5aae` (= `origin/main`), Contract `81680afa`

## Statusdefinition

| Status | Bedeutung |
|---|---|
| OFFEN | noch nicht begonnen |
| IN ARBEIT | begonnen, nicht vollständig |
| IMPLEMENTIERT | Code vorhanden, **nicht** durch automatische Tests belegt |
| GETESTET | Code vorhanden **und** durch automatische Tests gegen `alter_telegraf_test_mysql` belegt |
| ABGENOMMEN | vom Betreiber geprüft und freigegeben – vergibt **nur** der Betreiber |

„GETESTET“ heißt immer: automatischer Test, kein Browser-Durchgang.

**Letzter Testlauf:** `php artisan test` ergab **106 Tests, 34.720 Assertions, 0 Fehler** (der Ganzzahl-Prozenttest prüft zusätzlich 5,3 Mio. Fälle ohne Einzel-Assertion) (20.11.2026, MySQL 8.4 im Docker-Container). Die Nebenläufigkeitstests liefen zusätzlich dreimal einzeln, jeweils 9 von 9 grün.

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
| Kartengarantie (SetupIntent, Prüfung beim Anbieter). **Bis dahin:** Verlangt ein Tarif eine Karte, entsteht keine Buchung (503). | OFFEN (sichere Sperre GETESTET) | 5 |
| Belastung von Stornogebühr und No-Show, Freigabe der Karte | OFFEN | 5 |
| Erfassung durch den Betrieb (`operator-booking.ts`, gleiche Sperre) | OFFEN | 6 |
| Zimmer zuweisen, Bestätigen über die Admin-Oberfläche (die Logik `confirm` ist vorhanden) | OFFEN (`confirm`: IMPLEMENTIERT) | 6 |
| Preiskalender bearbeiten (`planPriceChange`) | OFFEN | 6 |
| Bestätigungsmail nach der Buchung (Ereignis `BookingPlaced` vorhanden). Antwort heute: `confirmationMail: null` | OFFEN | 8 |
| Verfügbarkeitsmeldung an den Vertriebskanal (Ereignisse vorhanden) | OFFEN | 7 |
| Buchungsstrecke als Blade-Seite `/hotel/buchen` (nur die JSON-Endpunkte sind fertig) | OFFEN | 3 |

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
- **Stornovorschau in der Buchungsliste der Verwaltung:** A rechnet dort mit dem Gesamtbetrag als „erste Nacht“ (`app/api/admin/hotel/buchungen/route.ts`). Die Abrechnung selbst nimmt korrekt die eingefrorene erste Nacht. Das wird mit Etappe 6 übertragen und dann zur Entscheidung vorgelegt.

### Sicherheitsrisiken und offene Punkte

| Risiko | Bewertung | Maßnahme |
|---|---|---|
| **IP hinter dem Proxy des Hosters:** Ohne konfigurierte vertrauenswürdige Proxys sieht Laravel die Proxy-IP. Dann teilen sich **alle** Gäste die Grenze „8 Buchungen je Aufrufer in 15 min“. | hoch für den Betrieb, vor dem Go-live zu lösen | Etappe 11: `trustProxies` passend zum Hoster. A verließ sich ungeprüft auf `X-Forwarded-For`, das fälschbar ist. |
| JSON-Endpunkte verlangen ein CSRF-Token | gewollt (Schutz), die Blade-Seite muss es mitsenden | Etappe 3 (`X-CSRF-TOKEN` aus dem `<meta>`) |
| Kartengarantie noch nicht übertragen | sicher: Bei verlangter Karte gibt es keine Buchung | Etappe 5 |
| Alle Buchungen des Hauses laufen nacheinander (eine Sperre) | bei 17 Zimmern unkritisch, eine Buchung dauert Millisekunden | beobachten |
| Paritäts-Fixtures (8 MB) im Repository | kein Geheimnis, nur künstliche Daten | – |

---

## Etappen 3 ff.

| Bereich | Status | Etappe |
|---|---|---|
| Öffentliche Website, Rechtsseiten wörtlich, Sitemap/robots, SEO je Seite | OFFEN (Metadaten-Gerüst vorhanden) | 3 |
| Restaurant: Reservierung, Tagesmenü, Vorlagen, Speisekarte, Gassenverkauf, PDFs | OFFEN | 4 |
| Kartengarantie und Stripe-Webhook (nur Testmodus) | OFFEN | 5 |
| Hotel-Verwaltung (13 Bereiche) | OFFEN | 6 |
| Vertriebskanal | OFFEN | 7 |
| E-Mail | OFFEN | 8 |
| Sicherheitsheader, Fehlerseiten | OFFEN | 9 |
| Datenübernahme PostgreSQL → MySQL (nur Testkopie) | OFFEN, Freigabe nötig | 10 |
| Hosting-Paket, TrustProxies, Cron | OFFEN | 11 |

## Optionale Erweiterungen aus B – nicht im Pflichtumfang

Audit-Log, Preis-Schnappschuss, zentrale `quote.ts` aus B, Gästesuche/Dublettenerkennung, GuestPicker, PriceEditor: nur dokumentiert, nicht übernommen. Die Preisberechnung einschließlich Kurtaxe folgt ausschließlich A.
