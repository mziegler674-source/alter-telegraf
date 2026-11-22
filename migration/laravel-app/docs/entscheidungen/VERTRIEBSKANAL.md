# Vertriebskanal: technische Möglichkeiten und Entscheidungsgrundlage

Stand: 22.11.2026 · Status: **zur Entscheidung. Keine zusätzliche Integration umgesetzt** (Vorgabe 22.11.2026).

Grundlage ist die Analyse der Quelle (`docs/booking-com-integration.md` im Next.js-Projekt, Stand Oktober 2026). Die Preise dort sind **nicht verifiziert** und müssen vor einer Entscheidung beim Anbieter bestätigt werden.

## 1. Stand heute

- Laravel hat dieselbe Kanal-Schicht wie A, mit dem Testanbieter „mock“ vollständig getestet (`ChannelSyncTest`, `HotelChannelsApiTest`, Browser 12/12):
  - Zuordnungen mit Bestätigungspflicht,
  - Aufträge mit Wiederholung,
  - Webhook mit Signatur und Idempotenz,
  - Überbuchungserkennung,
  - täglicher Abruf.
- Betrieb heute: **manueller Abgleich.**
  - Jede Buchung erzeugt in `/admin/hotel/kanaele` eine Aufgabe mit den freien Zimmern je Tag.
  - Diese Zahlen trägt der Betrieb im Extranet des Portals ein.
  - Es wird nichts übertragen, und die Seite behauptet das auch nicht.
- Eine echte Anbindung braucht eine neue Klasse, die `App\Services\Channel\ChannelProvider` erfüllt:
  - `pushAvailability(array $push): array` meldet die Verfügbarkeit je Zimmerart und Tag.
  - `fetchBookings(string $sinceIso): array` holt Reservierungen ab.
  - `readWebhook(string $rawBody, ?string $signature): ?array` liest Ereignisse und prüft die Signatur.

  Dazu kommt ein Eintrag in `ChannelConfig::provider()`. Zuordnung, Aufträge, Import, Verwaltung und Tests sind vorhanden.

## 2. Technisch infrage kommende Wege

| Weg | Beschreibung | Eignung für ein Haus mit 17 Zimmern |
|---|---|---|
| **C – manueller Abgleich** (heute) | Aufgaben mit fertigen Zahlen, Eintrag im Extranet von Hand | sofort verfügbar, 0 € zusätzlich. Fehleranfällig bei vielen Buchungen am selben Tag. |
| **B – Channel Manager mit API für ein eigenes PMS** | Das PMS spricht mit dem Channel Manager, der ist bei Booking.com, Expedia usw. zugelassen | **empfohlener Weg**, sobald Automatisierung gewünscht ist |
| **A – direkte Booking.com-Connectivity-API** | Zulassung als „Connectivity Partner“ nötig | für ein einzelnes Haus unverhältnismäßig: Zulassungsverfahren und Zertifizierung |

Kandidaten für Weg B:

| Anbieter | API für eigenes PMS | Stand der Prüfung |
|---|---|---|
| **Beds24** | ja, ausdrücklich dokumentiert | in A's Analyse belegt. Preis laut A ca. 16–35 €/Monat, **nicht verifiziert** |
| **Channex** | ja, API-first | Preis laut A ab ca. 130 USD/Monat, **nicht verifiziert**, für das Haus vermutlich zu teuer |
| SiteMinder, Smoobu, Cloudbeds, RoomRaccoon, Hotel-Spider u. a. | **nicht geprüft** | Vor einer Wahl wäre schriftlich zu bestätigen, dass ein **fremdes** PMS die Verfügbarkeit schreiben und Buchungen lesen darf. Viele dieser Anbieter verstehen sich selbst als PMS. |

## 3. Informationen, die für eine Entscheidung nötig sind

**Vom Betrieb:**
1. Welche Portale sind aktiv (Booking.com, Expedia, Airbnb, andere)? Wie viele Buchungen kommen je Monat über sie?
2. Werden Preise und Tarife je Portal unterschiedlich gepflegt? Gibt es Preisparität?
3. Wie oft kam es bisher zu Überbuchungen oder Nacharbeit durch den manuellen Abgleich?
4. Budget je Monat und Bereitschaft für einen Vertrag mit Mindestlaufzeit.
5. Wer pflegt Zuordnungen und Preise beim Anbieter?

**Vom Anbieter, schriftlich:**
1. Bestätigung, dass ein eigenes PMS per API angebunden werden darf, mit Dokumentation und **Testzugang (Sandbox)**.
2. Welche Funktionen genau: Verfügbarkeit schreiben, Preise schreiben, Buchungen lesen, Storno und Änderung, Webhooks mit Signatur.
3. Preis bei 17 Einheiten, Laufzeit, Kündigung.
4. **Kartendaten:**
   - Reichen Portale Kreditkarten oder virtuelle Karten weiter? Dann darf das PMS sie **nicht** speichern (PCI DSS).
   - Bevorzugt ist ein Anbieter, der Kartendaten bei sich behält und nur Referenzen liefert.
5. Auftragsverarbeitungsvertrag (DSGVO), Serverstandort.
6. Begrenzung der Anfragen und Verhalten bei Ausfällen.

**Folgen für Laravel nach einer Wahl:**
- Adapter schreiben und gegen die Sandbox testen. Geschätzt 2–4 Tage, abhängig von der Qualität der API.
- `CHANNEL_*` in `.env`.
- Zuordnungen in der Verwaltung bestätigen.
- Ergänzung in der Datenschutzerklärung: Übermittlung von Gastdaten an den Anbieter.

## 4. Empfehlung

Bis zur Entscheidung Weg C weiter betreiben. Bei Automatisierungswunsch zuerst Beds24 schriftlich mit den Fragen aus Abschnitt 3 anfragen, weil es als einziger Anbieter nachweislich ein eigenes PMS per API zulässt und am ehesten zur Größe des Hauses passt.
