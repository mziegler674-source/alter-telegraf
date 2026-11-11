# Offene Freigaben vor der Produktionsfreigabe

Stand: 29. Oktober 2026 (vierte Fassung)

Diese Liste enthält ausschließlich Punkte, die **nicht** aus dem Projekt
heraus entschieden werden können: Angaben, die nur der Betrieb kennt,
Entscheidungen mit rechtlicher Wirkung, und Änderungen an echten Daten.
Alles, was technisch lösbar war, ist gelöst und steht nicht hier.

Jeder Punkt nennt: was fehlt, wo es wirkt, und was ohne Freigabe passiert.

---

## 1. Testbuchung in der Originaldatenbank — **erledigt am 29.10.2026**

Freigegeben durch den Betreiber, ausgeführt und nachgeprüft. Dieser Punkt
ist abgeschlossen und bleibt nur als Nachweis stehen.

**Entfernt wurden genau drei Datensätze:**

| Objekt | Kennung | zweites Merkmal in der Anweisung |
|---|---|---|
| `hotel."syncJob"` | `id = 155` | `bookingId = 277` |
| `hotel.booking` | `id = 277` | `bookingNumber = 'AT-2026-435850'` |
| `hotel.guest` | `id = 207` | `email LIKE '%@example.invalid'` |

**Vor dem Schreiben geprüft (17 Prüfungen, alle übereinstimmend):** Ziel ist
die entfernte Originaldatenbank und nicht lokal; Buchungsnummer, Status,
Gast-ID, Betrag 288,00 €, An- und Abreise, Zahlungsweise unverändert;
`updatedAt` weiterhin `NULL`, also seit der Anlage nie geändert; keine
Kartenangaben; Gast 207 mit Test-Domäne und ohne weitere Buchung; alle
Fremdschlüssel erneut dynamisch aus `information_schema` erhoben; genau ein
`syncJob` mit Bezug auf diese Buchung, ohne Inhalt; Gesamtstand 11
Buchungen, 8 Gäste, 0 Zahlungsereignisse, Summe 3.664,95 €.

**Reihenfolge und ihr Grund.** Der Verweis von `guest` ist **RESTRICT** –
der Gast war erst nach der Buchung entfernbar; `bookingRoomGuest` fiel
dabei über CASCADE von `bookingRoom` mit. `syncJob` steht auf **SET NULL** –
ohne vorheriges Entfernen wäre eine Zeile ohne Buchungsbezug zurückgeblieben,
die erste überhaupt.

**Ergebnis:** `DELETE 1`, `DELETE 1`, `DELETE 1`. Die Nachprüfung lief
innerhalb derselben Transaktion vor dem `COMMIT`; bei jeder Abweichung wäre
`ROLLBACK` gelaufen.

**Integrität danach** (unabhängig, mit frischer Verbindung, 19 Prüfungen):

| Prüfung | Ergebnis |
|---|---|
| Buchung 277, Buchungsnummer, Gast 207, `example.invalid`-Adressen | je 0 |
| Verwaiste Verweise in zehn Tabellen (`bookingRoom`, `bookingRoomNight`, `bookingRoomGuest`, `bookingExtra`, `booking → guest`, `syncJob`, `paymentEvent`) | **je 0** |
| Buchungen / Gäste | 10 / 7 |
| Summe aller Buchungen | 3.376,95 € |
| Zahlungsereignisse | 0 |
| Buchungen im Zeitraum 07.–09.12.2026 | **0** – die Doppelzimmer-Einheit ist wieder frei |

Die zehn echten Buchungen sind unverändert, Fingerabdruck
`afb442d6b23c12f63397137ff31e7a90`, verbleibende Gast-IDs 13, 80, 202, 203,
204, 205, 206.

**Damit es nicht erneut geschieht:** `server-riegel.mjs` vergleicht vor dem
ersten Schreibzugriff den niedrigsten Grundpreis, den der angesprochene
Server nennt, mit dem der Datenbank, an der der Test hängt. Weichen sie ab,
bricht der Test ab, bevor etwas entsteht.

---

## 2. Stornostaffelung — **ausgeführt am 29.10.2026**

Freigegeben durch den Betreiber, über die Admin-Schnittstelle geschrieben
und nachgeprüft. Die Abschnitte 2a bis 2e bleiben als Begründung stehen;
2f nennt, was davon noch offen ist.

**Gesetzt wurde in der Originaldatenbank:**

| Objekt | ID | vorher | nachher |
|---|---|---|---|
| `cancellationRule` | 1 | 3 Tage / 100 % | **7 Tage / 90 %** |
| `cancellationRule` | 2 (neu) | – | **28 Tage / 70 %** |
| `cancellationRule` | 3 (neu) | – | **89 Tage / 40 %** |
| `cancellationPolicy` | 1 | „… bis 3 Tage vor Anreise." | „… bis 89 Tage vor Anreise. Danach gilt die Staffelung der AGBH 2006." |
| `cancellationPolicy` | 1 | Nichtanreise 100 % | **unverändert 100 %** |

Geschrieben wurde über `/api/admin/hotel/stornobedingungen`, also über
genau den Weg, den auch ein Klick im Verwaltungsbereich nimmt – kein SQL,
dieselbe Anmeldung, dieselbe Rollen- und Eingabeprüfung.

**Nachgewiesen davor und danach:** 10 Buchungen, 7 Gäste, Summe 3.376,95 €,
0 Zahlungsereignisse, Tarifzuordnung 1→1 und 2→1, Schnappschüsse aller
Buchungen – Fingerabdruck `dcdfaab7f65a` vor **und** nach dem Schreiben.
Keine künftige Buchung war ohne eigenen Schnappschuss, bestehende Buchungen
behalten also ihre ursprünglichen Bedingungen.

**Abnahme:** 12 Prüfungen gegen den laufenden Server, zweimal bestanden
(Testsystem und Produktionsbuild): öffentliche Stornoseite, Buchungsstrecke,
letzter kostenfreier Tag = Anreise minus 89, und die Widerspruchsfreiheit
zwischen der genannten Frist und der Staffel darunter.

### 2a. Wie der Code die Fristen auslegt

Eine Regel greift, wenn bis zur Anreise **weniger** als
`appliesFromDaysBefore` Tage verbleiben; greifen mehrere, gilt die mit dem
**kleinsten** Wert. Geprüft an 14 Grenztagen. Mit der Staffel 89/28/7 ergibt
das:

| verbleibende Tage | Satz |
|---|---|
| 90 und mehr | kostenfrei |
| 89 | kostenfrei (strikt kleiner – die Regel greift erst darunter) |
| 88 bis 29 | 40 % |
| 28 | 40 % |
| 27 bis 8 | 70 % |
| 7 | 70 % |
| 6 bis 0 | 90 % |

### 2b. Warum nicht 90 / 30 / 7, sondern **89 / 28 / 7**

Die AGBH rechnen in **Kalendermonaten und Wochen** (AGBH § 18.1: „Nach
Wochen oder Monaten bestimmte Fristen beziehen sich auf denjenigen Tage der
Woche oder des Monates, welcher durch seine Benennung oder Zahl dem Tage
entspricht"). Das Datenmodell kennt nur ganze Tage. Für alle 1.096
Anreisetage von 2027 bis 2029 durchgerechnet:

| AGBH-Frist | entspricht in Tagen | Vorgabe | sicher? |
|---|---|---|---|
| 3 Monate | **89** bis 92 | 90 | **nein** – an 56 von 1.096 Anreisetagen (5,1 %) ein Tag zu früh |
| 1 Monat | **28** bis 31 | 30 | **nein** – an 87 von 1.096 Anreisetagen (7,9 %) bis zu zwei Tage zu früh |
| 1 Woche | genau 7 | 7 | ja, exakt |

Beispiel: Anreise 01.03.2027. Ein Kalendermonat davor ist der 01.02.2027,
also 28 Tage. Mit der Grenze 30 verlangte die Website bei 29 verbleibenden
Tagen 70 %, während die veröffentlichten AGB noch 40 % vorsehen. Mit 28
stimmen beide überein.

Mit **89 / 28 / 7** ist die Website an jedem geprüften Anreisetag
höchstens so streng wie die veröffentlichten AGB. Die Abweichung geht
ausschließlich zugunsten des Gastes – die unangreifbare Richtung.

### 2c. Betroffene Datensätze in der Originaldatenbank

| Objekt | Kennung | heute | geplant |
|---|---|---|---|
| `hotel."cancellationPolicy"` | `id = 1`, `code = 'STANDARD'` | Beschreibung „Kostenlose Stornierung bis 3 Tage vor Anreise." | „Kostenlose Stornierung bis 89 Tage vor Anreise. Danach gilt die Staffelung der AGBH 2006." |
| `hotel."cancellationPolicy"` | `id = 1` | `noShowFeePercent = 100.00` | **unverändert 100,00** (vorbehaltlich rechtlicher Prüfung) |
| `hotel."cancellationRule"` | `id = 1` | 3 Tage / 100,00 % | **7 Tage / 90,00 %** |
| `hotel."cancellationRule"` | neu | – | 28 Tage / 70,00 % |
| `hotel."cancellationRule"` | neu | – | 89 Tage / 40,00 % |

**Betroffene Tarife** – beide verweisen auf Richtlinie 1 und werden
mittelbar geändert; an den Tarifzeilen selbst wird **nichts** angefasst:

| Tarif-ID | Code | Name | Verpflegung | `cancellationPolicyId` | `cardGuaranteeRequired` |
|---|---|---|---|---|---|
| **1** | `STANDARD_OHNE_FRUEHSTUECK` | Standard ohne Fruehstueck | `ROOM_ONLY` | 1 | `false` – bleibt |
| **2** | `STANDARD_MIT_FRUEHSTUECK` | Standard mit Fruehstueck | `BREAKFAST` | 1 | `false` – bleibt |

Weitere Richtlinien existieren nicht, weitere Tarife existieren nicht.

### 2d. Auswirkungen

| Bereich | Wirkung |
|---|---|
| `/stornobedingungen` | Zeigt die drei Stufen und den letzten kostenfreien Tag. Liest bei jedem Aufruf (`force-dynamic`), folgt also automatisch. |
| Buchungsstrecke | Die Vorschau nennt künftig einen viel früheren letzten kostenfreien Tag (Anreise minus 89 Tage statt minus 3) und als erste Gebühr 40 % statt 100 %. |
| Adminbereich | *Hotel → Stornobedingungen* kann Regeln anlegen, ändern und löschen (POST/PATCH/DELETE). **Kein SQL nötig** – die Änderung ist vollständig über die Oberfläche möglich. |
| **Bestehende Buchungen** | **Nicht betroffen.** Acht der zehn Buchungen führen einen eigenen Schnappschuss. Die zwei ohne Schnappschuss (id 13, id 270) erhalten gar keine Gebührenberechnung – `app/api/admin/hotel/buchungen/route.ts` rechnet ausschließlich aus dem Schnappschuss. Beide liegen ohnehin in der Vergangenheit. Nur eine Buchung hat künftige Anreise (id 274, 12.11.2026), und sie hat einen Schnappschuss. |
| Spätere Stripe-Belastungen | Die Belastung folgt derselben Berechnung. Eine mildere Staffel bedeutet kleinere Beträge; der Ablauf bleibt gleich. Solange `cardGuaranteeRequired = false` ist, wird ohnehin nichts belastet. |

### 2e. Vorab behoben: ein Fehler, den erst die Staffel sichtbar machte

`freeUntilDaysBefore` in `lib/hotel/cancellation.ts` nahm das **kleinste**
`appliesFromDaysBefore` statt des größten. Bei einer einzigen Regel sind
beide Werte identisch – deshalb fiel es nie auf. Mit der dreistufigen Staffel
behauptete die Seite „Kostenlose Stornierung bis 7 Tage vor Anreise",
unmittelbar über der Zeile „Ab weniger als 89 Tage vor Anreise berechnen wir
40 %" – ein Widerspruch auf derselben Seite. Betroffen waren außerdem die
Vorschau in der Buchungsstrecke, der Schnappschuss jeder neuen Buchung und
damit Admin und Gastmails.

Korrigiert auf das Maximum und am echten Code belegt: nach dem Neubau nennt
der Server denselben Tag wie die Rechnung erwartet, bei vier Anreiseterminen
je letzter kostenfreier Tag und Gebühr geprüft.

### 2f. Zwei Tage Unterschied zur Tabelle im Auftrag

Der Auftrag beschreibt die Staffel einmal als **Bänder** und einmal als
**Schreibplan**. Beide meinen nicht dasselbe:

| | Bändertabelle | Schreibplan (ausgeführt) |
|---|---|---|
| gespeicherte Schwellen | 89 / 29 / 8 | **89 / 28 / 7** |
| 40 % gilt für | 29–88 Tage | 28–88 Tage |
| 70 % gilt für | 8–28 Tage | 7–27 Tage |
| 90 % gilt für | 0–7 Tage | 0–6 Tage |

Ausgeführt wurde der **Schreibplan**, aus einem messbaren Grund. Die
veröffentlichten AGBH 2006 sagen in Punkt 5.6 wörtlich „**bis** 1 Woche vor
dem Ankunftstag 70 %" und erst „**in der letzten Woche** … 90 %". Wer genau
sieben Tage vorher storniert, fällt damit noch in das 70-Prozent-Band.
Nach § 915 ABGB geht eine Unklarheit in den eigenen Bedingungen ohnehin zu
Lasten dessen, der sie verfasst hat.

Gegengerechnet wurde das über **1.096 Anreisetage × 101 Stornotage**, also
110.696 Einzelfälle, gegen die kalendarische Rechnung der AGB:

| Staffel | strenger als die AGB | milder | gleich |
|---|---:|---:|---:|
| **89 / 28 / 7** | **0** | 5.265 | 105.431 |
| 89 / 29 / 8 | **1.152** | 4.225 | 105.319 |

89 / 29 / 8 wäre an **jedem einzelnen** Anreisetag strenger gewesen als die
AGB, die diese Website selbst verlinkt – nämlich bei genau sieben Tagen
vorher, plus an 56 Tagen, an denen der Kalendermonat nur 28 Tage hat.

**Wenn der Betrieb die Bändertabelle wörtlich will**, sind es drei Klicks
unter *Hotel → Stornobedingungen*: Regel 1 von 7 auf 8, Regel 2 von 28 auf
29. Die Beschreibung bleibt gleich, weil die kostenfreie Frist 89 Tage in
beiden Fällen dieselbe ist. Zu bedenken ist dann der Widerspruch zu den
eigenen AGB.

### 2g. Rechtlich weiterhin offen

1. **Nichtanreise bei 100 %.** Die AGBH nennen keinen eigenen Satz für die
   Nichtanreise und regeln die letzte Woche mit 90 %. Ob 100 % daneben
   Bestand hat, ist eine Rechtsfrage. Der Wert steht unverändert auf 100 %.
2. **Rechtliche Prüfung** der Staffel insgesamt. Eine automatisierte
   Prüfung ersetzt keine österreichische Rechtsberatung.

---

## 3. Kartengarantie an den echten Tarifen aktivieren

Beide aktiven Tarife (IDs 1 und 2, siehe 2c) haben
`cardGuaranteeRequired = false`.

**Wirkung ohne Freigabe:** Die Buchungsstrecke verlangt keine Karte;
Stripe bleibt im Leerlauf. Technisch ist die Kartengarantie vollständig
geprüft, nur nicht scharfgestellt.

**Nötige Freigabe:** Betriebliche Entscheidung (welcher Tarif, ab wann) und
rechtliche Prüfung des Ablaufs, insbesondere der Frage, auf welcher
Grundlage eine spätere Belastung erfolgt. Die Umschaltung erfolgt über
*Hotel → Preise/Tarife* und betrifft nur dieses eine Datenfeld. Vorher sind
die Schritte in [`produktion.md`](produktion.md) Abschnitt 4 abzuarbeiten.

---

## 4. Impressum: fehlende Angaben

### 4a. Recherchiert – vom Betrieb zu bestätigen

Diese drei Angaben ergeben sich aus dem Gesetz und dem bekannten Sitz
(Grabenstraße 12, 8010 Graz). Sie sind **nicht** erfunden, aber auch nicht
aus einer Urkunde des Betriebs belegt, und deshalb noch nicht eingetragen:

| Angabe | Recherchierter Wert | Grundlage |
|---|---|---|
| Firmenbuchgericht | **Landesgericht für Zivilrechtssachen Graz** | Es führt das Firmenbuch für seinen Sprengel; zuständig ist das Gericht am Sitz des Unternehmens (§ 14 UGB) |
| Gewerbe- bzw. Aufsichtsbehörde | **Magistrat der Stadt Graz** | Gewerbeverfahren sind in Graz dem Magistrat übertragen; als Aufsichtsbehörde nach § 5 Abs. 1 Z 6 ECG nennen Grazer Betriebe ebenfalls den Magistrat |
| Wirtschaftskammer | **Wirtschaftskammer Steiermark** | Die Mitgliedschaft entsteht nach § 2 Abs. 2 WKG kraft Gesetzes für jedes Unternehmen, das der Gewerbeordnung unterliegt – ohne Beitrittserklärung |

Offen bleibt dabei die **Fachgruppe** (Hotellerie und/oder Gastronomie). Im
WKO-Firmenverzeichnis war kein Eintrag zum Betrieb auffindbar; die
Fachgruppenzuordnung steht auf dem Beitragsbescheid der Wirtschaftskammer.

### 4b. Am 29.10.2026 amtlich bestätigt – erledigt

**Die UID `ATU65173377` ist verifiziert.** Das MIAS/VIES-Register der
Europäischen Kommission – die amtliche Prüfstelle für
Umsatzsteuer-Identifikationsnummern – liefert:

| Feld | Antwort des Registers |
|---|---|
| `isValid` | **true** |
| Name | **WFH Hotel-Gastronomie GmbH** |
| Anschrift | **Grabenstraße 12, AT-8010 Graz** |

Name und Anschrift stimmen genau mit den Betreiberangaben überein. Die
Nummer ist damit nicht mehr nur formal gültig, sondern dem Unternehmen
zugeordnet. `lib/site.ts` führt jetzt `uidBestaetigt: true`, und der
entsprechende offene Punkt auf `/impressum` ist entfernt.

**Nebenbefund aus dem Abgleich mit der echten Website:** Das Impressum auf
altertelegraf.at nennt **weder** die Firmenbuchnummer **noch** die UID,
**keine** E-Mail-Adresse, und unter der Überschrift „Offenlegung nach § 25
Mediengesetz" steht kein Text. Unser Impressum ist damit inhaltlich
vollständiger als das bestehende.

### 4c. Nur vom Betrieb zu liefern

| Angabe | Status |
|---|---|
| Firmenbuchnummer `FN 333746 d` | durch Wirtschafts-Auskunft zur Anschrift belegt, **nicht** durch einen Firmenbuchauszug – bitte bestätigen |
| Fachgruppe der Wirtschaftskammer | siehe 4a; der WKO-Eintrag des Betriebs ist vorhanden, die Detailseite war nicht abrufbar |

**Wirkung ohne Freigabe:** `/impressum` zeigt die belegten Angaben und
benennt die fehlenden sichtbar als offen. Ein unvollständiges Impressum ist
verwaltungsstrafbewehrt. Eingetragen wird anschließend nur in `lib/site.ts`.

**Keine rechtliche Prüfung ersetzt diese Liste.** Dass die Seiten technisch
vorhanden sind, sagt nichts über ihre inhaltliche Richtigkeit.

---

## 5. Datenschutz: offene Angaben

### 5a. Aus dem Code bestimmbar – die Auftragsverarbeiter

Diese Dienste spricht die Anwendung tatsächlich an. Für jeden ist ein
Auftragsverarbeitungsvertrag nötig; im Projekt ist keiner dokumentiert:

| Dienst | Wofür | Erkannt an |
|---|---|---|
| **Vercel** | Hosting und Auslieferung | `vercel.json`, `VERCEL_PROJECT_PRODUCTION_URL` in `lib/site.ts` |
| **Prisma Data Platform** | Datenbank (`pooled.db.prisma.io`) | `DATABASE_URL` |
| **Stripe** | Kartengarantie, sobald aktiviert | `api.stripe.com`, `js.stripe.com` |
| **World4You** | SMTP-Versand, sobald eingerichtet | `.env.example`; derzeit **nicht gesetzt**, es wird nichts verschickt |
| **Google** | Kartenausschnitt auf `/restaurant` | `www.google.com/maps/embed` |

**Bereits richtig gelöst:** Der Kartenausschnitt lädt erst nach einem Klick
und weist vorher darauf hin, dass Google dabei die IP-Adresse erhält.
Nachgemessen über elf öffentliche Seiten: **keine einzige** lädt ungefragt
eine fremde Ressource (0 externe `src`-Verweise). Die Verweise auf
Lieferando, Foodora, Wolt, `policies.google.com`, `dsb.gv.at` und
`ombudsstelle.at` sind reine Verlinkungen und laden nichts.

### 5b. Nur vom Betrieb zu liefern

| Punkt | Status |
|---|---|
| Auftragsverarbeitungsverträge für die fünf Dienste in 5a | nicht dokumentiert – die Erklärung behauptet keine |
| Serverstandort | nicht benannt, weil nicht bestätigt |
| Aufbewahrungsdauer der Serverprotokolle | offen |
| Löschkonzept für Buchungen, Reservierungen und Protokolle | offen; **die Anwendung löscht nichts automatisch** |
| Datenschutzbeauftragter | nicht dokumentiert – es wird keiner behauptet. Bei einem Betrieb dieser Größe regelmäßig nicht verpflichtend, das ist aber zu prüfen |

**Nötige Freigabe:** Angaben bzw. Entscheidungen des Betriebs. Die Stellen
sind in `/datenschutz` als offen gekennzeichnet und nicht erfunden.

---

## 6. Passwort des Adminkontos

**Erledigt und am 29.10.2026 nachgeprüft (Code).** `scripts/create-admin.mjs`
enthält kein Passwort mehr. Fünf Abbruchwege belegt:

| Fall | Ergebnis |
|---|---|
| Standardziel (Originaldatenbank) ohne `--produktion` | Abbruch, Code 1, **nichts verbunden** |
| `--produktion` angegeben, Ziel ist aber die Testdatenbank | Abbruch |
| Unbekannter Schalter (`--loeschen`) | Abbruch, Code 1 |
| `ADMIN_PASSWORD` nicht gesetzt | Abbruch, Code 1 |
| Passwort zu kurz bzw. das frühere Repository-Passwort | Abbruch, Code 1, mit Begründung |

Die Zielprüfung läuft **vor** jeder Verbindung. Im Repository sind keine
Zugangsdaten verfolgt: nur `.env.example` mit ausschließlich leeren Werten,
`.env` und `.env.local` sind über `.gitignore` ausgeschlossen.

**Erledigt am 29.10.2026 – Konto umbenannt und Passwort gesetzt.**
Freigegeben durch den Betreiber. In der Originaldatenbank gibt es weiterhin
**genau ein** Konto, `id=1`, Rolle `admin`, angelegt am 10.09.2026:

| | vorher | nachher |
|---|---|---|
| Adresse | `admin@altertelegraf.at` | **`hotel@altertelegraf.at`** |
| Passwort | unbekannt | neu gesetzt, bcrypt mit Kostenfaktor 12 |
| Rolle | `admin` | unverändert |
| Anzahl Konten | 1 | **1** – es wurde keines angelegt |

Das alte Passwort wurde **nicht** getestet; ein solcher Abgleich wäre ein
Passworttest gegen ein echtes Konto gewesen.

**Nachgeprüft, ohne Zugangsdaten auszugeben:** 9 Prüfungen gegen das
Testsystem und 6 gegen die Originaldatenbank – alte Adresse wird mit 401
abgewiesen, falsches Passwort mit 401, neue Zugangsdaten mit 200; der
Sitzungskeks ist `HttpOnly` und `SameSite=lax`; die Schreibweise der
Adresse spielt keine Rolle; `/admin`, `/admin/hotel/gaeste` und
`/admin/hotel/buchungen` sind angemeldet erreichbar und ohne Sitzung
gesperrt.

**Dafür erweitert: `scripts/create-admin.mjs`.** Das Skript konnte eine
Adresse bisher nicht ändern – ein Aufruf mit der neuen Adresse hätte ein
**zweites** Konto angelegt, während das alte mit seinem alten Passwort
gültig geblieben wäre. Neu sind:

* `--email-neu=<adresse>` benennt das vorhandene Konto um. Findet das
  Skript unter `ADMIN_EMAIL` kein Konto, bricht es ab, statt eines
  anzulegen; gehört die Zieladresse bereits einem anderen Konto, ebenfalls.
* `ADMIN_PASSWORD_DATEI` liest das Passwort aus einer Datei. Eine
  Umgebungsvariable steht in der Prozessliste und in der Verlaufsdatei der
  Eingabeaufforderung; eine Datei lässt sich danach löschen.

Beide Wege wurden zuerst gegen die Testdatenbank durchgespielt, samt der
beiden Abbruchfälle.

**Wichtig für den Betrieb:** Das jetzt gesetzte Passwort wurde im Auftrag
im Klartext genannt und ist damit **nicht mehr nur dem Betreiber bekannt**.
Für den produktiven Zugang ist ein neues, selbst gewähltes Passwort
sicherer:

```
# PowerShell, im Projektverzeichnis
$env:ADMIN_PASSWORD = "<neues Passwort, mind. 12 Zeichen, Gross, klein, Ziffer>"
node scripts/create-admin.mjs --produktion --passwort-neu-setzen
Remove-Item Env:ADMIN_PASSWORD
```

Dabei gilt `ADMIN_EMAIL` nicht mehr als Standard – das Konto heißt jetzt
`hotel@altertelegraf.at`, also:

```
$env:ADMIN_EMAIL = "hotel@altertelegraf.at"
```

Bestehende Anmeldungen bleiben bis zum Ablauf ihres Sitzungstokens gültig
(7 Tage). Sollen sie sofort enden, ist zusätzlich `AUTH_SECRET` zu wechseln –
das macht **alle** Tokens unmittelbar ungültig.

### 6a. Offengelegte Datenbankkennwörter – Rotation durch den Betreiber

Am 29.10.2026 wurden bei einer Prüfabfrage versehentlich die vollständigen
Verbindungszeichenfolgen von `DATABASE_URL` und `DATABASE_URL_TEST` samt
Kennwörtern im Sitzungsprotokoll ausgegeben. Beide gelten als offengelegt.

**Risikoeinschätzung, gemessen am 29.10.2026:**

| | Cloud-Datenbank | Lokale Testdatenbank |
|---|---|---|
| Erreichbar von | Internet (`pooled.db.prisma.io`) | PostgreSQL lauscht zwar auf allen Schnittstellen, **`pg_hba.conf` lässt aber nur `127.0.0.1` und `::1` zu** |
| Risiko | **hoch** – sofort zu rotieren | gering – nur von diesem Rechner aus nutzbar, trotzdem zu wechseln |
| Benutzer | `prisma_migration` | `postgres` (Superuser) |

**Was ich nicht tun kann und warum.** Das Kennwort der Cloud-Datenbank wird
beim Anbieter vergeben; dafür ist die Prisma-Konsole nötig, zu der dieses
Projekt keinen Zugang hat. Das Kennwort des lokalen `postgres`-Superusers zu
ändern, würde jedes andere Werkzeug auf diesem Rechner treffen, das ihn
verwendet – das ist eine Entscheidung des Betreibers, nicht des Projekts.

**Schritte für die Cloud-Datenbank:**

1. In der Prisma-Konsole für diese Datenbank ein neues Kennwort bzw. eine
   neue Verbindungszeichenfolge erzeugen.
2. Den neuen Wert in **Vercel** unter den Projekt-Umgebungsvariablen als
   `DATABASE_URL` eintragen.
3. Lokal `.env` anpassen (die Datei ist über `.gitignore` ausgeschlossen).
4. **Neu deployen** – Umgebungsvariablen wirken erst beim nächsten Build.
5. Die alte Zeichenfolge beim Anbieter widerrufen, falls er das getrennt
   anbietet.
6. Prüfen ohne Ausgabe von Zugangsdaten:
   `node scripts/testdb-run.mjs npx prisma db verify` für die Testdatenbank
   und `npx prisma db verify` für die Produktionsdatenbank – beide müssen
   „Database marker and schema match contract" melden.

**Schritte für die lokale Testdatenbank:**

```
# psql als Superuser, im Projektverzeichnis nicht noetig
ALTER USER postgres WITH PASSWORD '<neues Kennwort>';
```

Danach `DATABASE_URL_TEST` in `.env.local` anpassen und mit
`node scripts/testdb-run.mjs node -e "process.exit(0)"` prüfen – der Riegel
meldet Datenbankname und Port, ohne Zugangsdaten auszugeben.

**Empfehlung darüber hinaus:** Die Testdatenbank läuft heute als
`postgres`-Superuser. Eine eigene Rolle mit Rechten nur auf
`alter_telegraf_test` wäre besser; das ist unabhängig von der Rotation und
wurde nicht eigenmächtig geändert.

**Nicht betroffen:** Im Repository ist kein Geheimnis eingecheckt. Die ganze
Git-Historie wurde durchsucht – `.env` und `.env.local` wurden nie
hinzugefügt, die Treffer auf `sk_live_`, `sk_test_` und `whsec_` sind
ausschließlich Präfixprüfungen im Code und Beispiele in der Dokumentation.

---

## 7. Tarifnamen ohne Umlaute

Die Tarife heißen in der Originaldatenbank `Standard ohne Fruehstueck` und
`Standard mit Fruehstueck`, die Beschreibungen lauten
`Uebernachtung ohne Verpflegung.` und `Uebernachtung inklusive Fruehstueck.`
Diese Texte erscheinen für Gäste auf `/stornobedingungen` („Gilt für: …")
und in der Buchungsstrecke. Die Korrektur ist eine Änderung an echten Daten
und wurde deshalb nicht vorgenommen – sie erfolgt im Admin unter
*Hotel → Preise/Tarife*.

Vorschlag: „Standard ohne Frühstück" / „Standard mit Frühstück",
„Übernachtung ohne Verpflegung." / „Übernachtung inklusive Frühstück."

---

## 8. Speisekarten — **vollständig seit 29.10.2026**

Beide fehlenden Dateien sind inzwischen hinterlegt. Alle acht Karten
antworten unter `/karten/<slug>` mit `200` und `application/pdf`:

| Karte | Größe | Inhalt geprüft |
|---|---:|---|
| Hendl-Spezialitäten | 182 kB | **Scan**, siehe unten |
| Suppen, hausgemachte Salate & Beilagen | 131 kB | ja |
| Fischgerichte & Vegetarisch | 151 kB | ja |
| Gourmet | 151 kB | ja |
| Nachspeisen | 151 kB | ja |
| Getränkekarte | 152 kB | ja |
| Weinkarte | 152 kB | ja |
| **Gassenkarte** | 28 kB | **ja – jetzt die richtige** |

**Die Gassenkarte stimmt jetzt.** Der entpackte Text beginnt mit
„Alter Telegraf · Gassenverkauf – GASSENVERKAUF – Speisen zum Mitnehmen“
und führt Hauptspeisen mit Preisen (1/2 Grillhendl 9,90; 1/2 Backhendl
13,90; Backhendlsalat 15,90 …). Die früher dort liegende Suppen- und
Salatkarte ist ersetzt.

**Offen: Hendl-Spezialitäten ist ein Scan.** Die Datei meldet als Producer
`EPSON Scan`, enthält **eine Seite mit einem Bild und null Schriften**. Die
anderen sieben Karten sind gesetzte PDFs. Folgen:

* kein markierbarer, kopierbarer oder durchsuchbarer Text,
* für Screenreader nicht lesbar,
* beim Zoomen unschärfer als die übrigen Karten.

Die Karte wird ausgeliefert und ist lesbar – das ist kein Fehler der
Anwendung. **Empfehlung an den Betrieb:** dieselbe Karte als gesetzte PDF
nachreichen, so wie die anderen sieben. Hochladen unter *Admin → Karten*.

**Bereits behoben (Darstellung):** Eine Kachel ohne hinterlegte PDF trug
früher denselben Pfeil wie die verlinkten Karten und versprach damit einen
Verweis, den es nicht gab. Sie ist jetzt ohne Pfeil, ohne Mauszeiger-Effekt
und mit dem Hinweis „Derzeit nicht als PDF verfügbar“. Ebenfalls behoben:
Die Gassenverkaufsseite erzeugte in diesem Zustand eine **zweite, leere
Überschrift erster Ordnung**.

---

## 9. Weitere Inhalte, die der Betrieb beisteuern muss

| Punkt | Wirkung |
|---|---|
| Tiere im Haus: erlaubt? Entgelt? | `/agb` nennt dazu bewusst keine Zahl |
| Weitere Gastgartenfotos | bestehende Bilder werden mehrfach verwendet |
| Zielfarben der Lieferdienst-Schaltflächen | derzeit die am 24.09.2026 geprüften Markenfarben |

---

## 10. Stripe-Live-Betrieb

Nicht umgeschaltet und ohne ausdrückliche Freigabe auch nicht umzuschalten.
Die sieben Schritte stehen vollständig in
[`produktion.md`](produktion.md) Abschnitt 4. Stand heute geprüft:
`STRIPE_SECRET_KEY` und `STRIPE_PUBLISHABLE_KEY` sind **Testschlüssel**
(`sk_test_` / `pk_test_`), `STRIPE_WEBHOOK_SECRET` ist ein `whsec_`-Wert aus
`stripe listen`, `STRIPE_ALLOW_LIVE` ist **nicht gesetzt**,
`charges_enabled: false`.

---

## 11. E-Mail-Versand — **nicht eingerichtet**

`SMTP_HOST`, `SMTP_USER`, `SMTP_PASSWORD` und `SMTP_FROM` sind nicht
gesetzt. Solange auch nur einer fehlt, verschickt die Anwendung **gar
nichts**: `lib/mail/service.ts` vermerkt den Versuch als `SKIPPED`,
protokolliert ihn und lässt Buchung oder Reservierung unberührt. Der
Serverstart sagt das auch deutlich:

```
Mailversand nicht eingerichtet. Fehlende Variablen:
SMTP_HOST, SMTP_USER, SMTP_PASSWORD, SMTP_FROM
```

**Was das Projekt erwartet** (vollständig in `.env.example`):

| Variable | Pflicht | Bedeutung |
|---|---|---|
| `SMTP_HOST` | ja | Postausgangsserver |
| `SMTP_USER` | ja | Postfachkennung |
| `SMTP_PASSWORD` | ja | Kennwort des Postfachs |
| `SMTP_FROM` | ja | Absenderadresse, vorgesehen `hotel@altertelegraf.at` |
| `SMTP_PORT` | nein | Standard 587 |
| `SMTP_SECURE` | nein | ohne Angabe: 465 implizit, sonst STARTTLS erzwungen |
| `SMTP_REPLY_TO` | nein | Antwortadresse der Gastmails |
| `RESERVATION_NOTIFICATION_EMAIL` | nein | Benachrichtigung über neue Tischreservierungen |

Der Kopfkommentar in `lib/mail/transport.ts` nennt **World4You** als
vorgesehenen Anbieter – dort liegt auch die Website. Die Zugangsdaten des
Postfachs kennt nur der Betrieb; erfundene Werte kommen nicht in Frage.

**Aufgeräumt werden sollte außerdem:** In `.env.local` stehen noch
`RESEND_API_KEY` und `RESEND_FROM_EMAIL` aus einer früheren Fassung. Der
heutige Code benutzt sie **nirgends** – er spricht ausschließlich SMTP
über Nodemailer. Ein ungenutzter Schlüssel ist unnötiges Risiko: beim
Anbieter widerrufen und die beiden Zeilen entfernen.

**Bereits angepasst, damit nichts Falsches behauptet wird:**

* `/datenschutz` sagte im Präsens, Bestätigungen würden über den eigenen
  Mailserver versandt. Dort steht jetzt zusätzlich, dass der Versand noch
  nicht eingerichtet ist und die Bestätigung in diesem Fall auf der
  Abschlussseite erfolgt.
* `/agb` versprach unbedingt eine Bestätigung per E-Mail. Jetzt ist die
  Bestätigungsseite der genannte Nachweis, und der Text sagt, dass das
  Ergebnis des Versands auf derselben Seite steht.
* Die Buchungsstrecke war bereits ehrlich: Sie schreibt „unterwegs“ nur
  bei `SENT` und sonst „konnten wir gerade nicht verschicken“.

**Erst getestet, wenn tatsächlich zugestellt.** Bis dahin gilt der Versand
als offen. Für automatisierte Läufe gibt es `MAIL_TRANSPORT=mock`.

---

## 12. Frühstücksseite — offene Betreiberfragen

Die Seite `/fruehstueck` ist angelegt, in Navigation, Fußbereich und
Sitemap verlinkt. Sie nennt bewusst **keinen Preis** und behauptet nicht,
das Frühstück sei im Zimmerpreis enthalten – beides hängt am gewählten
Angebot und wird in der Buchungsstrecke ausgewiesen. Ebenso wenig steht
dort, etwas sei hausgemacht, regional oder biologisch.

| Punkt | Status |
|---|---|
| **Bildrechte** | Alle Dateien tragen `©ErikFarid` im Namen. Die Seite nennt „Fotos: Erik Farid“. Ob eine Nutzungsvereinbarung für die Website besteht, ist im Projekt **nicht dokumentiert** und vom Betrieb zu klären. |
| **Personenaufnahmen** | Drei Fotos (Nr. 20, 21, 24) zeigen einen Mitarbeiter deutlich erkennbar. Sie wurden **nicht übernommen**: Für ein Bildnis braucht es eine Einwilligung (§ 78 UrhG). Liegt sie vor, können sie nachträglich ergänzt werden. |
| **Markenprodukte** | Ein Foto (Nr. 10) zeigt Portionspackungen mit Markenaufdruck groß im Bild. Nicht übernommen – rechtlich unbedenklich, aber kein gutes Aushängeschild. |
| **Frühstückszeiten** | Nicht dokumentiert, daher nicht genannt. |
| **Preis / Inklusivleistung** | Siehe oben – bewusst offen gelassen. |

**Technisch:** Aus 27 Originalen (8K, zusammen rund 650 MB) wurden 23
ausgewählt und als WebP in zwei Breiten (800 und 1600 Pixel, das Titelbild
zusätzlich 2400) abgelegt – zusammen **2,7 MB**. Die Originale bleiben
unverändert in `fruestueck-fotos/` und gehören nicht ins Repository.

---

## 13. Was **nicht** im Browser geprüft wurde

In dieser Umgebung steht kein Browser zur Verfügung. Geprüft wurde über
HTTP und am ausgelieferten Markup: Struktur, Metadaten, `alt`-Texte,
Beschriftungen, Verweise, Statuscodes und die Endpunkte. **Nicht** geprüft
sind Darstellung, Bewegung, Fokusringe und Bedienung mit der Hand.

Diese Punkte bleiben offen und sind vom Betrieb einmal durchzuklicken:

**Verwaltung → Gäste und Buchungen (neues Detailfenster)**

1. „Öffnen“ – erscheint das Fenster mittig über der Liste, Tabelle dahinter sichtbar?
2. „Schließen“, das × und ein Klick daneben – schließen alle drei?
3. Steht die Liste danach **an derselben Stelle** wie vorher?
4. Escape schließt?
5. Tabulator – bleibt der Fokus im Fenster und wandert nicht dahinter?
6. Nach dem Schließen – liegt der Fokus wieder auf „Öffnen“ derselben Zeile?
7. „Bearbeiten“ → speichern → öffnet sich die Detailansicht mit den neuen Werten?
8. „Bearbeiten“ → „Abbrechen“ – bleibt alles unverändert?
9. Eine Buchung mit vielen Zimmern – scrollt der Inhalt **im Fenster**, bleibt die Kopfzeile stehen?
10. Auf dem Telefon – lesbar, bedienbar, nichts abgeschnitten?

**Frühstücksseite**

11. Pfeile, Punkte, Pause und Abspielen – reagieren sie?
12. Wechselt die Bilderfolge von allein, und hört sie beim Bedienen auf?
13. Wischen auf dem Telefon – blättert es?
14. Ein Galeriebild antippen – öffnet das Vollbild, schließt Escape, blättern die Pfeiltasten?
15. Mit „weniger Bewegung“ im Betriebssystem – steht die Folge still?
16. Laden die Bilder zügig, auch mobil?

**Buchungsstrecke und 3-D Secure**

Der Abschluss einer 3-D-Secure-Abfrage ist der einzige Teil der
Kartengarantie, den kein Skript nachweisen kann: Stripe zeigt dabei eine
eigene Seite der Bank, und erst die Bestätigung dort bringt den Vorgang
von `requires_action` auf `succeeded`. Automatisiert ist belegt, dass
`requires_action` **erkannt und nicht als Erfolg gewertet** wird – die
Rückkehr danach nicht.

**Vorbereitung** (Stand 01.11.2026 bereits erfüllt):

* Kartengarantie ist in `alter_telegraf_test` eingeschaltet, an beiden Tarifen.
* Testserver: `node scripts/testdb-run.mjs npx next start --port 3001`
* Prüfen, dass der Server den **Testpreis 92 €** nennt – nicht 93 €.
  Nennt er 93 €, bedient er die Originaldatenbank: **sofort abbrechen.**

**Durchgang A – Authentifizierung erfolgreich abschließen**

17. <http://localhost:3001/hotel/buchen> öffnen, Zeitraum und Zimmer wählen.
18. Im Schritt „Prüfen“ muss der Block **„Kreditkarte als Garantie“** erscheinen.
19. Karte **4000 0027 6000 3184** eingeben (verlangt 3-D Secure), Ablaufdatum
    beliebig in der Zukunft, Prüfziffer beliebig dreistellig.
20. Absenden → es muss ein Fenster von Stripe mit der Abfrage der Bank erscheinen.
21. Dort auf **Complete** klicken.
22. Erwartet: Rückkehr in die Buchungsstrecke, Buchung wird abgeschlossen,
    Bestätigungsseite mit Buchungsnummer.
23. Im Adminbereich prüfen: Zahlungsart **Kreditkarte als Garantie**,
    Kartenmarke und letzte vier Ziffern vorhanden, **kein** Belastungsdatum.

**Durchgang B – Authentifizierung abbrechen**

24. Dasselbe bis Schritt 20, dann im Stripe-Fenster auf **Fail** klicken
    oder das Fenster schließen.
25. Erwartet: **keine** Buchung, eine Fehlermeldung in der Buchungsstrecke,
    und im Adminbereich ist keine neue Buchung zu sehen.

**Durchgang C – abgelehnte Karte**

26. Karte **4000 0000 0000 0002** eingeben (wird immer abgelehnt).
27. Erwartet: **keine** Buchung, Meldung über die abgelehnte Karte.

**Nach dem Test**

28. Die Testbuchungen in `alter_telegraf_test` wieder entfernen und die
    Stripe-Testkunden im Dashboard löschen.
29. Die Kartengarantie bleibt in der Testdatenbank eingeschaltet. In der
    **Originaldatenbank** bleibt sie aus, bis Stripe live ist – mit
    Testschlüsseln weist Stripe echte Karten ab, eine eingeschaltete
    Garantie würde auf einer öffentlichen Seite **jede** Buchung verhindern.

**Allgemein**

20. Mobile Darstellung aller Hauptseiten.
21. Tastaturbedienung und sichtbare Fokusringe.
22. Kontraste in der Praxis.

---

## 14. Was einer Produktionsfreigabe heute entgegensteht

In dieser Reihenfolge:

1. **Punkt 6a** – die am 29.10.2026 offengelegten Datenbankkennwörter. Die
   Rotation der Cloud-Datenbank ist die **dringendste Einzelmaßnahme**
   dieser Liste; sie braucht die Konsole des Anbieters. Schritte in 6a.
2. **Punkt 4** – unvollständiges Impressum. Verwaltungsstrafbewehrt. Die UID
   ist seit 29.10.2026 amtlich bestätigt; Firmenbuchgericht, Gewerbebehörde
   und Wirtschaftskammer sind recherchiert und nur zu bestätigen, die
   Fachgruppe fehlt.
3. **Punkt 11** – kein E-Mail-Versand. Weder Gäste noch das Haus werden
   über eine Buchung oder Reservierung benachrichtigt. Es fehlen allein die
   Zugangsdaten des Postfachs.
4. **Punkt 2g** – rechtliche Prüfung der Stornostaffel und der 100 % bei
   Nichtanreise. Die Staffel selbst ist gesetzt und geprüft.
5. **Punkt 5** – offene Datenschutzangaben, insbesondere die fünf
   Auftragsverarbeitungsverträge, der Serverstandort und das Löschkonzept.
6. **Punkt 6** – das jetzt gesetzte Adminpasswort wurde im Auftrag im
   Klartext genannt. Vor dem Echtbetrieb durch ein selbst gewähltes
   ersetzen.
7. `NEXT_PUBLIC_SITE_URL` in der Produktionsumgebung setzen **und danach neu
   deployen** – die Variable wirkt erst beim Bauen. Messung und Begründung in
   [`produktion.md`](produktion.md). Am 29.10.2026 erneut belegt: Mit
   gesetzter Variable gebaut, liefern `sitemap.xml`, `robots.txt` und die
   Canonical-Verweise die richtige Domain.
8. **Punkt 13** – ein Durchgang im Browser, einschließlich 3-D Secure und
   mobiler Darstellung. Automatisiert ist das nicht zu ersetzen.

**Erledigt:** Punkt 1 (Testbuchung entfernt), Punkt 2 (Stornostaffel
gesetzt), Punkt 6 (Adminkonto umbenannt, Passwort gesetzt), Punkt 8
(alle acht Karten hinterlegt).

**Stehen einer Freigabe nicht entgegen:** Punkt 3 und Punkt 10
(Kartengarantie und Stripe Live). Ohne sie läuft die Buchungsstrecke mit
Zahlung vor Ort. Punkt 7 (Tarifnamen ohne Umlaute) und Punkt 12
(Frühstücksangaben) sind Schönheitsfehler, keine Blocker.
