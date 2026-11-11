# Übergabe: Website-Audit und Betreiberänderungen

**Stand:** 19.10.2026, Ende der Sitzung

**Branch:** `main` · **HEAD:** `b502382` ("price of the rooms changeable, daily menu design fixed, booking formular case sensitive")

**Veröffentlicht:** nichts. Kein Commit, kein Push, kein Deployment.

Dieses Dokument ist die Fortsetzungsgrundlage nach einem Reset. Es sagt, was

fertig ist, was offen ist, wo genau abgebrochen wurde und welche Frage vor

dem Weitermachen beantwortet sein muss.

---

## 0. Arbeitsstand sichern und wiederherstellen

Alle Änderungen liegen **unversioniert** im Arbeitsbaum. Gesichert unter:

| Datei | Inhalt |

| --- | --- |

| `docs/handoff/arbeitsstand-2026-10-19.patch` | vollständiger Diff gegen `HEAD`, inklusive der vier Umbenennungen |

| `docs/handoff/arbeitsstand-2026-10-19-neue-dateien.txt` | Liste der unversionierten Pfade |

| `assets-archiv/zimmer/` | die drei aus der Galerie entfernten Originalbilder |

Umfang: 22 geänderte Dateien, 513 Zeilen dazu, 75 entfernt.

**Wiederherstellen**, falls der Arbeitsbaum verloren geht:

```bash

git checkout b502382

git apply docs/handoff/arbeitsstand-2026-10-19.patch

```

Die drei unversionierten Pfade (`assets-archiv/`, `docs/handoff/`,

`lib/hotel/city-tax.ts`) sind **nicht** im Patch enthalten — `lib/hotel/city-tax.ts`

muss im Zweifel neu geschrieben werden; der Inhalt ist unten beschrieben.

---

## 1. ⚠️ Blockierende Frage: Was bedeutet das „G" in G37–G40 und G73–G76?

**Das ist vor jedem weiteren Schritt an den Zimmerbildern zu klären.**

Im ersten Auftrag hieß es „Bilder Nr. 37, 38, 39 und 40". Die Bilddateien im

System heißen `p037.jpg` … `p088.jpg`. Ich habe daraus **p037–p040**

abgeleitet und danach gehandelt. In der letzten Nachricht ist von

**G37–G40** und **G73–G76** die Rede — mit einem „G", das in keinem

Dateinamen, keiner Datenbankspalte und keiner Kennung des Projekts vorkommt.

Zwei mögliche Lesarten:

| Lesart | Folge |

| --- | --- |

| **A: G = p** (gleiche Nummern, anderes Präfix) | Was ich getan habe, war richtig. G73–G76 wären `p073`, `p074`, `p075`, `p076`. |

| **B: G ist eine andere Zählung** | Dann habe ich **die falschen drei Bilder entfernt** und muss sie zurückholen. |

**Indiz für Lesart A:** Unter A ergibt der neue Auftrag einen schlüssigen

Sinn. `p073`, `p074`, `p075` liegen **bereits** in der Galerie „Doppelzimmer

mit Schlafsofa". `p076` liegt dagegen beim **Doppelzimmer** (Bild-ID 61, Alt-Text

„Großes Doppelzimmer mit Sitzgruppe und Fernseher") — das wäre genau das

Bild, das zu verschieben oder zu ergänzen wäre. Das passt zur Anweisung,

G73–G76 zu priorisieren.

**Nicht geprüft**, weil es Produktionsdaten verändert hätte. Vor dem

Weitermachen bitte beim Betrieb nachfragen:

> Sind mit G37–G40 und G73–G76 die Dateien `p037`–`p040` und `p073`–`p076`

> gemeint, oder gibt es eine separate Nummerierung (z. B. aus einem

> Fotoordner oder einer Bildliste des Fotografen)?

**Rückbau ist jederzeit möglich:** Die drei entfernten Bilder liegen als

Dateien in `assets-archiv/zimmer/` und können im Adminbereich unter

*Hotel → Zimmerarten → Bilder* wieder hochgeladen werden.

---

## 2. Erledigt

### 2.1 Gassenverkauf statt Gästeverkauf — **fertig**

- Ordner umbenannt (`git mv`, Historie erhalten):

  `app/restaurant/gaesteverkauf` → `app/restaurant/gassenverkauf`,

  `app/admin/gaesteverkauf` → `app/admin/gassenverkauf`

- `next.config.ts`: dauerhafte 301-Weiterleitung beider alten Adressen

- Beschriftungen geändert in `components/Navbar.tsx`, `app/admin/page.tsx`,

  `app/restaurant/page.tsx`, `app/restaurant/speisekarte/page.tsx`,

  `app/restaurant/gassenverkauf/page.tsx`, `app/admin/gassenverkauf/page.tsx`

- `lib/menu/constants.ts`: `MENU_LABELS.GAESTEVERKAUF` → `"Gassenverkauf"`

- **Bewusst unverändert:** der Datenbankwert `GAESTEVERKAUF` im Enum

  `menu_kind`. Eine Umbenennung wäre eine Enum-Migration gegen Production.

> **Zu prüfen:** Der Betreiber nennt „die Korrektur der

> Gassenverkauf-Beschriftung" als Priorität. Nach meinem Stand ist sie

> vollständig umgesetzt. Möglicherweise ist eine **weitere** Stelle gemeint,

> die ich nicht gefunden habe — etwa in einer PDF, im Google-Eintrag oder auf

> einem Schild. Im Code findet `grep -rn "Gästeverkauf\|gaesteverkauf" app/ components/ lib/`

> keine Treffer mehr. Bitte nachfragen, welche Beschriftung konkret falsch ist.

### 2.2 Zimmerbilder „Doppelzimmer mit Schlafsofa" — **teilweise**

**Entfernt (nach Sicherung):** `p039.jpg` (ID 72), `p037.jpg` (ID 79),

`p038.jpg` (ID 80). Galerie von 18 auf 15 Bilder.

`p040.jpg` war **nicht** in dieser Galerie — es liegt beim Doppelzimmer

(ID 59) und wurde dort gelassen.

**Aktuelle Reihenfolge (Zimmerart 4):**

| # | Datei | Motiv |

| --- | --- | --- |

| 1 | **p044.jpg** | **Titelbild**, Gesamtansicht mit Doppelbett und Schlafsofa |

| 2 | p045.jpg | Schlafsofa, Schrank und Bad |

| 3 | p067.jpg | Wohnbereich mit Ecksofa |

| 4 | p074.jpg | Großes Zimmer mit Sofa und Luster |

| 5 | p075.jpg | Wohnbereich mit Sitzgruppe und Schrankwand |

| 6 | p065.jpg | Raumansicht mit Sitzgruppe |

| 7 | p066.jpg | Sitzgruppe und Schrank |

| 8 | p073.jpg | Doppelbett vor dem Fenster |

| 9 | p086.jpg | Doppelbett mit offenem Bad |

| 10 | p041.jpg | Badezimmer mit Dusche und WC |

| 11 | p042.jpg | Waschbecken und Spiegel |

| 12 | p043.jpg | Dusche und WC |

| 13 | p088.jpg | Badezimmer, zweite Ansicht |

| 14 | p046.jpg | Zimmersafe im Schrank |

| 15 | p048.jpg | Föhn im Bad |

Andere Kategorien unverändert: Einzelzimmer 11 Bilder, Doppelzimmer 17.

**Wichtig für die Fortsetzung:** Zimmerbilder liegen **ausschließlich als

Blobs in der Datenbank** (`hotel.RoomTypeImage.data`), nicht im Repository.

Die im Auftrag genannten Ordner `doppelzimmer_mitschlafsofa1/2/3` existieren

weder im Repository noch sonst auf diesem Rechner — ich habe danach gesucht.

### 2.3 Tagesmenü: Fehler „Menü bereits vorhanden" — **fertig**

Zwei Fehler, beide behoben:

1. Das Menü **wurde gespeichert**; danach meldete die Route, dass die

   *Vorlage* schon existiert, und die Oberfläche zeigte das als **roten

   Fehler**. Jetzt: grüner Hinweis, Speichern gilt als erfolgreich.

2. Die Suche lief über `first({ description: null })`. In SQL ist `NULL` mit

   nichts gleich — eine Vorlage **ohne Beschreibung** wurde nie

   wiedergefunden und bei jedem Speichern neu angelegt. Der Vergleich läuft

   jetzt in JavaScript (`findMatchingTemplate` in `lib/menu/constants.ts`),

   zusätzlich gelten „17.5" und „17.50" als derselbe Preis.

Dateien: `app/api/admin/tagesmenue/route.ts`, `app/admin/tagesmenue/page.tsx`,

`lib/menu/constants.ts`.

### 2.4 Nächtigungsabgabe — **fertig (Code), nicht live getestet**

`lib/hotel/city-tax.ts` (neu). Der Satz hängt am **Datum der Nacht**:

| ab | Satz je Person und Nacht |

| --- | --- |

| bis 31.12.2026 | 2,50 € |

| ab 01.01.2027 | **2,80 €** |

Deshalb wird je Nacht gerechnet. Ein Aufenthalt vom 30.12. bis 2.1. zerfällt

in zwei Abschnitte, die getrennt ausgewiesen und gespeichert werden. Ein

neuer Satz ist eine Zeile in `CITY_TAX_RATES` — ohne Migration.

- Eigene Position, nie im Zimmerpreis, **nie rabattiert**, genau einmal.

- **Kinder befreit** (Entscheidung des Betriebs), an einer Stelle:

  `taxablePersons`.

- Gespeichert als `BookingExtra` mit der Leistung `CITY_TAX`, je Satz eine

  Zeile. `Booking.extrasTotal` enthält Frühstück **und** Abgabe; die Mail

  trennt beides wieder.

- Berührt: `lib/hotel/pricing.ts`, `lib/hotel/booking-service.ts`,

  `lib/hotel/operator-booking.ts`, `lib/mail/notifications.ts`,

  `lib/mail/templates/hotel-booking.ts`, `app/hotel/buchen/page.tsx`,

  `docs/hotel-pms.md`.

### 2.5 Gassenkarte als PDF — **Code fertig, Datei fehlt**

`lib/menu/cards.ts`: neue Karte `gassenkarte` mit `scope: "GASSENVERKAUF"`;

die sieben bestehenden Karten haben `scope: "SPEISEKARTE"` und sind sonst

unberührt. Sie erscheint automatisch im Adminbereich unter „Karten".

Der vorhandene Mechanismus wird genutzt: Größenprüfung (max. 4 MB),

Inhaltsprüfung (`%PDF-`), feste Kennungen statt freier Pfade, Austausch

ersetzt, Löschen entfernt nur die Datei. Kein externer Dienst.

**Offen:** Es ist noch **keine PDF hochgeladen** — bis dahin erscheint der

Download auf der öffentlichen Seite nicht.

> **Nachtrag 28.10.2026:** Inzwischen liegt unter `gassenkarte` eine PDF —
> aber die **falsche**. Der entpackte Text ist eine Suppen- und Salatkarte,
> der gespeicherte Dateiname lautet
> `Hendl-Eck_Suppen_Salate_Beilagen_EINE_SEITE_ABSTAND_FIX.pdf`. Die Karte
> „Hendl-Spezialitäten" hat weiterhin keine Datei. Beides ist in
> [`freigaben.md`](freigaben.md) Punkt 8 mit dem Nachweis festgehalten; es
> sind echte Daten und wurde deshalb nicht selbst geändert.

### 2.6 Lieferpartner, Bilder, Texte — **fertig**

- `components/DeliveryLinks.tsx`: Partner in **beiden** Darstellungen

  unterscheidbar (bisher nur im Footer). Farbe nie hinter Text, Name immer

  daneben, 44 px Mindesthöhe.

- Bildausschnitt `center` → `50% 45%` und Abdunkelung 55 % → 40 % in

  `app/page.tsx`, `app/hotel/page.tsx`, `app/restaurant/page.tsx`.

- Familienbetrieb auf Start-, Hotel- und Restaurantseite benannt, ohne

  erfundene Geschichte, Jahreszahlen oder Auszeichnungen.

---

## 3. Offen

### 3.1 Priorität laut Betreiber

1. **G73–G76 zuordnen.** Blockiert durch die Frage in Abschnitt 1. Unter

   Lesart A wäre zu tun: prüfen, ob `p076` (derzeit Doppelzimmer, ID 61) zum

   Doppelzimmer mit Schlafsofa gehört, und es gegebenenfalls umhängen.

   `p073`, `p074`, `p075` liegen bereits richtig.

2. **G37–G40 entfernen.** Unter Lesart A erledigt, siehe 2.2. Unter Lesart B

   rückgängig zu machen.

3. **Gassenverkauf-Beschriftung.** Im Code vollständig; bitte klären, welche

   Stelle gemeint ist (siehe 2.1).

### 3.2 Fehlende Zulieferungen des Betriebs

| Was | Warum |

| --- | --- |

| Die drei Bildordner `doppelzimmer_mitschlafsofa1/2/3` | existieren nicht; ohne sie keine zusätzlichen Originalbilder |

| Mehr Gastgarten-Fotos | es gibt genau zwei, beide bereits eingebunden |

| PDF für „Gassenkarte" | Karte angelegt, Datei fehlt |

| PDF für „Hendl-Spezialitäten" | einzige der sieben Karten ohne Datei |

| Zielfarben der Lieferpartner | derzeit die geprüften Markenfarben; „ändern" ohne Zielwert hieße erfinden |

| Hochformat-Zuschnitt des Hausbildes | 16:9 auf Hochkant-Handy bleibt eng |

### 3.3 Fachlich offen

- **Abgabenrecht:** Kinderbefreiung ist umgesetzt wie entschieden; ob die

  Grazer Verordnung das deckt und ob eine Altersgrenze gilt, ist ungeprüft.

- **Bestandsbuchungen** wurden nicht neu berechnet. Die Abgabe gilt ab der

  nächsten Buchung.

- **Sechs zusätzliche Speisekartenbereiche:** Nach meinem Befund sind das die

  sieben vorhandenen Karten; sechs haben eine PDF. Falls etwas anderes

  gemeint war, ist es offen — ich habe nichts erfunden und nichts umbenannt.

---

## 4. Prüfstand am Ende der Sitzung

| Prüfung | Ergebnis |

| --- | --- |

| `npx tsc --noEmit` | ohne Befund |

| `npm run build` | erfolgreich, neue Adressen im Manifest |

| ESLint, 18 berührte Dateien | keine **neuen** Befunde (3 Altfehler bestehen auch in `HEAD`) |

| `prisma db verify` | Marker und Schema passen, keine Migration |

| Testsuiten (rein, ohne Datenbank) | **491 bestanden, 0 gescheitert** |

Suiten im Scratchpad: `test-abgabe` (65), `test-menue` (37),

`test-mail-vorlagen` (68), `test-preise` (166), `test-zustimmung` (82),

`test-karte-zuordnung` (73).

> **Achtung:** Der Scratchpad wurde in dieser Sitzung schon einmal geleert.

> Die Suiten und der TypeScript-Resolver `mail-resolver.mjs` sind **nicht**

> im Repository und können nach einem Reset fehlen. Sie sind

> rekonstruierbar, kosten aber Zeit.

---

## 5. Datenbank

**Keine Migration, keine Schemaänderung.** `prisma/contract.prisma` ist

unberührt.

Geschrieben wurde ausschließlich das vom Betrieb Freigegebene:

- drei `RoomTypeImage`-Zeilen entfernt (nach Sicherung als Datei),

- `sortOrder` und `isPrimary` der verbleibenden 15 neu gesetzt.

Die Leistung `CITY_TAX` wird beim ersten Buchungsvorgang automatisch

angelegt (`ensureCityTaxService`) — das ist noch **nicht** passiert.

Buchungen, Gäste, Menüs, Karten und Preise sind unverändert. Der

Einzelzimmer-Grundpreis steht inzwischen auf 93,00 € statt 92,00 €; das

stammt aus der Arbeit des Betriebs am Preiskalender, nicht aus dieser

Sitzung.

**Stripe und Kartengarantie sind unverändert** — `lib/hotel/payment/`,

`app/api/zahlung/`, `app/api/hotel/zahlung/`, `components/hotel/CardGuarantee.tsx`,

`lib/hotel/consent.ts`, `lib/rate-limit.ts` wurden nicht angefasst.

---

## 6. Wo genau abgebrochen wurde

Abgebrochen **nach** dem Abschlussbericht der Betreiberänderungen und **vor**

jeder Arbeit an G73–G76, auf Wunsch des Betriebs wegen knappem

Sitzungsbudget.

Der letzte Schreibzugriff auf die Datenbank war das Korrigieren der Galerie

(Abschnitt 2.2). Danach wurden nur noch Code und Dokumentation geändert.

**Erster Schritt nach dem Reset:**

1. Die Frage aus Abschnitt 1 beantworten lassen (G-Nummerierung).

2. Erst danach die Galerie weiter anfassen.

3. Alles andere aus Abschnitt 3 braucht Zulieferungen, keinen Code.

Nichts committet, nichts gepusht, kein Deployment, nichts an Domain, DNS

oder Vercel geändert.
7. Vollständiger Fortsetzungsauftrag für Claude Code nach dem Session-Reset
An Claude Code: Lies zuerst dieses gesamte Übergabedokument, insbesondere die Abschnitte 0–6. Setze die Arbeit nach dem Reset anhand dieses Auftrags fort. Verlasse dich auf den tatsächlich vorhandenen Arbeitsbaum und prüfe den aktuellen Status, statt Änderungen aus diesem Bericht blind als weiterhin vorhanden anzunehmen.

Ziel
Setze den Website-Audit und die Betreiberänderungen für Alter Telegraf / Hendl-Eck fort. Erhalte alle bereits erledigten Arbeiten und vermeide doppelte oder widersprüchliche Änderungen. Arbeite lokal und sicher. Die bestehende Live-Website auf altertelegraf.at muss unverändert online bleiben.
Unverhandelbare Sicherheitsregeln
- Kein Commit, kein Push, kein Deployment.
- Keine Änderungen an Domain, DNS, Vercel-Konfiguration oder Production-Umgebungsvariablen.
- Keine Änderungen an Production-Datenbank, Buchungen, Gästen, Preisen, Menüs oder Karten, außer eine ausdrücklich freigegebene, unbedingt notwendige Änderung wurde zuvor mit dem Betreiber geklärt. Im Zweifel nur lesen und berichten.
- Stripe und Kartengarantie nicht verändern.
- Keine Migration, kein Reset, kein Löschen und kein Überschreiben ohne ausdrückliche Freigabe.
- Keine Quelldateien oder Bilder endgültig löschen. Bei nötigen Änderungen erst sichern.
- Niemals fehlende Fotos, PDFs, Markennamen, Farben, Öffnungszeiten, Ausstattungen, Lieferanten, Zertifikate oder Familiengeschichte erfinden.
- Die Datenbankkennung GAESTEVERKAUF bleibt bestehen. Nur sichtbare Beschriftungen und URLs werden angepasst; keine Enum-Migration.
- Verifiziere den tatsächlichen Arbeitsbaum und git status, bevor du Änderungen machst. Sichere bereits vorhandene Änderungen. Verwirf oder überschreibe keine unversionierten Änderungen.
- Falls ein Schritt eine Production-Datenbank berühren könnte, stoppe diesen Schritt und frage nach, statt zu raten.
Vorgehensweise bei knappem Session-Budget
1. Lies dieses Übergabedokument und prüfe git status, aktuellen Branch und HEAD.
2. Prüfe, ob die in Abschnitt 0 genannten Sicherungsdateien und die unversionierten Änderungen tatsächlich vorhanden sind.
3. Vermeide eine erneute Vollanalyse des gesamten Projekts. Untersuche gezielt nur die Dateien, die für den nächsten sicheren Schritt erforderlich sind.
4. Erledige zuerst eindeutige, sichere lokale Aufgaben. Für alles, was von einer Rückfrage oder fehlenden Datei abhängt, dokumentiere klar den Blocker.
5. Führe passende lokale Prüfungen aus, sofern verfügbar. Verwende niemals Production als Testdatenbank.
6. Aktualisiere dieses Übergabedokument am Ende mit erledigten Aufgaben, geänderten Dateien, Tests, offenen Punkten und dem exakten nächsten Schritt. Keine Commit-/Push-/Deployment-Aktion.
Priorität 1: Zimmergalerie „Doppelzimmer mit Schlafsofa“
Der Betreiber verlangt, dass für diese Zimmergalerie ausschließlich die vier Bilder G73, G74, G75 und G76 in genau dieser Reihenfolge verwendet werden. G73 soll Titelbild, erstes Galeriebild und Vorschau auf der Zimmerkarte sein. G37, G38, G39 und G40 sollen aus dieser Galerie entfernt werden. Quelldateien dürfen nicht endgültig gelöscht und andere Zimmerkategorien nicht versehentlich verändert werden.

Wichtig: Der bisherige Arbeitsbericht zeigt, dass die Kennung „G“ nicht eindeutig auf einen Dateinamen abgebildet werden konnte. Die bisherigen Annahmen G73 = p073.jpg usw. sind nicht bestätigt. Die Zimmerbilder liegen laut Bericht als Blobs in hotel.RoomTypeImage.data in der Datenbank; sie liegen nicht als normale Bilddateien im Repository. Der vorherige Eingriff entfernte p039.jpg, p037.jpg und p038.jpg aus der Galerie und sicherte sie in assets-archiv/zimmer/. p040.jpg war nicht in dieser Galerie.

Daher:
- Nicht raten und keine weitere Galerieänderung vornehmen, bevor die Zuordnung von G37–G40 und G73–G76 sicher belegt ist.
- Prüfe, ob die vier G-Bildkennungen in einer vom Betreiber bereitgestellten Bildliste, einem Fotoordner, Dateimetadaten oder einer anderen eindeutig zuordenbaren Quelle vorhanden sind.
- Wenn keine verlässliche Zuordnung existiert, formuliere dem Betreiber genau diese eine Rückfrage: „Sind G37–G40 und G73–G76 die Bildkennungen aus einer separaten Fotoliste, oder meinst du die Dateien p037–p040 und p073–p076?“
- Bis zur Klärung: nichts verschieben, nicht neu zuordnen und keine Bilder aus der Datenbank entfernen.
- Falls die Rückfrage in der aktuellen Sitzung nicht beantwortet werden kann, dokumentiere den Punkt als blockiert und fahre mit anderen sicheren Aufgaben fort.
- Wenn eine Datenbankänderung erforderlich ist, prüfe zuerst die tatsächliche DB-Verbindung. Keine Änderungen an Production ohne ausdrückliche Freigabe.
Priorität 2: Sichtbare Beschriftung „Gassenverkauf“
Der Betreiber meldete, dass auf /restaurant/gassenverkauf die große Überschrift noch „Gästeverkauf“ lautet. Der Arbeitsbericht sagt zwar, dass bereits alle Treffer im Code entfernt wurden; verifiziere daher den aktuellen Stand, statt die Arbeit als sicher erledigt anzunehmen.
- Suche gezielt in allen sichtbaren Website-Texten nach Gästeverkauf, gaesteverkauf und ähnlichen sichtbaren Varianten.
- Prüfe besonders Seitenüberschrift/Hero, Navigation, Footer, Restaurantseiten, Adminnavigation, Metadaten und Weiterleitungen.
- Verwende für die sichtbare Bezeichnung „Gassenverkauf“.
- Interne DB-Werte und das Enum GAESTEVERKAUF nicht ändern.
- Prüfe die öffentliche Route /restaurant/gassenverkauf und die Adminroute, soweit lokal möglich.
- Wenn die Beschriftung bereits korrekt ist, nicht unnötig umbauen; dokumentiere stattdessen genau, wo die noch falsche Anzeige auftreten könnte, falls sie außerhalb des Codes liegt.
Priorität 3: Restaurant-Menü und Gassenkarte
- Den Fehler beim Tagesmenü „Menü bereits vorhanden“ beibehalten als erledigt, sofern der aktuelle Code das bestätigt. Nicht zurückbauen.
- Für die Gassenkarte eine vollständige, einzelne PDF-Karte unterstützen, die öffentlich heruntergeladen und im Adminbereich ausgetauscht werden kann. Keine separate PDF je Gericht.
- Der bisherige Bericht sagt, dass der Code dafür vorbereitet ist, aber die PDF-Datei noch fehlt. Erfinde keine PDF und verwende keine Speisekarte als Ersatz.
- Die fehlende PDF muss vom Betreiber bereitgestellt werden. Bis dahin klar dokumentieren, dass der öffentliche Download erst nach dem Upload funktioniert.
- Die PDF „Hendl-Spezialitäten“ fehlt laut Bericht ebenfalls. Keine Ersatzdatei erzeugen.
- Die früher erwähnten „sechs zusätzlichen Speisekartenbereiche“ sind nicht eindeutig identifiziert. Keine Kategorien erfinden, umbenennen oder hinzufügen, bis der Betreiber die gewünschten Namen liefert.
- Bestehende Karten und Menüs nicht löschen oder überschreiben.
Priorität 4: Gastgarten und Bilder
- Die vom Betreiber im Chat gesendeten Originalfotos des Gastgartens verwenden, wenn sie im lokalen Projekt oder in einer zugänglichen, eindeutig identifizierten Upload-Datei tatsächlich verfügbar sind.
- Chatbilder nicht als lokal vorhanden voraussetzen. Wenn die Originale im Projekt nicht auffindbar sind, keine Stock- oder KI-Bilder als Ersatz verwenden; bitte um die Dateien.
- Den Gastgarten auf Startseite und Restaurantseiten angemessen hervorheben. Bilder responsiv und mit passendem Zuschnitt verwenden; keine Funktionen oder Ausstattung behaupten, die nicht belegt sind.
- Keine Bilddateien löschen. Keine fremden Stockbilder oder generierten Bilder einbauen.
Priorität 5: Hotel und Unternehmensdarstellung
- Bildausschnitt des Hauses auf Start-, Hotel- und Restaurantseite prüfen; mobile Darstellung berücksichtigen. Keine Originalbilder ersetzen, wenn kein passendes Bildmaterial vorhanden ist.
- Den Familienbetrieb sichtbar hervorheben, aber nur mit belegbaren Aussagen. Keine Jahreszahlen, Familienhistorie, Auszeichnungen oder anderen Fakten erfinden.
- Regionale Produkte und verantwortungsvolle Hendl-Haltung stärker kommunizieren, aber keine Aussagen wie „keine Massentierhaltung“, Bio, Freilandhaltung oder Zertifizierungen ohne konkrete Belege/Supplier-Informationen verwenden. Fehlende Belege als offene Betreiberfrage dokumentieren.
- Die Nächtigungsabgabe nur anhand der bestehenden Implementierung und gesicherten fachlichen Angaben prüfen. Die im bisherigen Bericht genannte Staffelung von 2,50 € bis 31.12.2026 und 2,80 € ab 01.01.2027 sowie die Kinderbefreiung sind fachlich nicht abschließend verifiziert. Keine steuer-/abgabenrechtliche Aussage als bestätigt darstellen und keine Bestandsbuchungen neu berechnen. Bei Bedarf als offenen Prüfpunkt markieren.
- Zimmerpreise, Buchungen und bestehende Preis-Snapshots nicht verändern.
Priorität 6: Lieferpartner und Layout
- Die Lieferpartner-Darstellung auf Website und Footer konsistent und gut lesbar halten.
- Keine Markenfarben erfinden. Wenn der Betreiber andere Farben verlangt, aber keine Zielfarben angegeben hat, die Rückfrage dokumentieren.
- Responsive Layouts, Navigation, Links, Formulare, Buttons, Bilder und SEO-Metadaten im Umfang der geänderten Seiten prüfen.
- Keine neuen Behauptungen zu Öffnungszeiten, Ausstattung, Lieferbedingungen oder Angeboten einführen.
Tests und Abschluss
Führe nur sichere lokale Prüfungen durch, sofern die nötigen Abhängigkeiten verfügbar sind:
- npx tsc --noEmit
- npm run build
- passende gezielte Tests und Lint-Prüfungen
- keine Tests, die versehentlich gegen die Production-Datenbank schreiben
Wenn npx oder Node.js nicht verfügbar ist, installiere nicht eigenständig globale Tools und ändere nicht die Systemkonfiguration. Dokumentiere den konkreten Fehler.

Am Ende dieses Dokuments einen Abschnitt „Fortsetzungsprotokoll“ ergänzen mit:
- Datum/Uhrzeit und aktuellem Branch/HEAD
- tatsächlich erledigten Punkten
- geänderten Dateien
- ausgeführten Prüfungen mit Ergebnis
- noch offenen Aufgaben und den jeweils benötigten Informationen/Dateien
- genauer nächster sicherer Aktion
Abschlussbedingungen: Nichts committen, nichts pushen, kein Deployment, keine Vercel-/Domain-/DNS-Änderungen, keine Production-DB-Änderungen und keine Stripe-Änderungen. Berichte ehrlich, was wirklich ausgeführt wurde; behaupte keine erfolgreiche Umsetzung, wenn sie nicht geprüft wurde.

---

## 8. Fortsetzungsprotokoll

### Lauf vom 19.10.2026, nach dem Reset

**Branch:** `main` · **HEAD:** `b502382` · **Arbeitsbaum:** 26 Einträge, alle
unversioniert — nichts committet, nichts gepusht, kein Deployment.

**Vorbemerkung zum Dateinamen:** Der Auftrag nannte
`docs/handoff/Übergabe_Website_Audit_mit_Fortsetzungsauftrag.md`. Diese Datei
existiert nicht. Abschnitt 7 steht in **dieser** Datei
(`docs/claude-handoff-website-audit.md`); danach wurde gearbeitet.

**Arbeitsstand geprüft (Abschnitt 0):** Alle drei Sicherungen vorhanden —
`arbeitsstand-2026-10-19.patch` (1242 Zeilen, 4 Umbenennungen enthalten),
`arbeitsstand-2026-10-19-neue-dateien.txt`, `assets-archiv/zimmer/` mit
p037/p038/p039. Unversionierte Änderungen unangetastet, nichts überschrieben.

#### Erledigt

**Priorität 2 — die Überschrift war tatsächlich noch falsch.**

Der Betreiber hatte recht, mein vorheriger Bericht war an dieser Stelle
falsch. Die H1 auf `/restaurant/gassenverkauf` lautete weiterhin
„Gästeverkauf", weil das Wort im JSX **über zwei Knoten geteilt** ist:

```jsx
<h1 …>
  Gäste
  <span className="block …">verkauf.</span>
</h1>
```

Eine Suche nach `Gästeverkauf` konnte das nicht finden — der
zusammenhängende String existiert im Code nicht. Korrigiert auf `Gassen` +
`verkauf.`; zusätzlich der Komponentenname `GaesteverkaufAdminPage` →
`GassenverkaufAdminPage`.

Geändert: `app/restaurant/gassenverkauf/page.tsx`,
`app/admin/gassenverkauf/page.tsx`.

Nachkontrolle: `grep` über `app/`, `components/`, `lib/`, `public/` findet
keinen Treffer mehr, auch nicht als getrennte Schreibweise. Die übrigen
„Gäste"-Vorkommen meinen Personen (Gästezahl, Gästeverwaltung) und bleiben.

**Lehre für die Fortsetzung:** Bei Beschriftungen nie allein auf
Volltextsuche verlassen — im JSX werden Wörter für die Typografie getrennt.

#### Blockiert

**Priorität 1 — Zimmergalerie. Nichts verändert, wie angewiesen.**

Die Zuordnung der G-Kennungen ließ sich nicht belegen. Geprüft wurde:

| Quelle | Ergebnis |
| --- | --- |
| Ordner `doppelzimmer_mitschlafsofa1/2/3` | existieren nicht, auch außerhalb des Repositories nicht |
| G-Kennungen im Projekt (`G0?[0-9]{2}`) | **kein einziger Treffer** |
| Bildliste, Seed, Konfiguration | `scripts/seed-hotel.mjs` enthält keine Bildnamen |
| **Metadaten der Bilddateien** | **keine** — die JPEGs enthalten nur JFIF, Quantisierungs- und Huffman-Tabellen. Kein EXIF, kein IPTC, kein XMP, damit kein Originaldateiname |

Die Metadatenprüfung ist neu in diesem Lauf und schließt die letzte
denkbare technische Quelle aus. **Die Zuordnung ist im Projekt nicht
herstellbar; sie kann nur vom Betreiber kommen.**

Erschwerend: Der Auftrag verlangt, dass die Galerie **ausschließlich** aus
G73–G76 bestehen soll — also vier Bilder. Das steht im Widerspruch zum
früheren Auftrag („Ersetze die vorhandene Galerie nicht pauschal durch nur
drei Bilder", „Behalte alle anderen passenden Bilder bei"). Derzeit enthält
die Galerie 15 Bilder. Auch das ist zu klären, bevor etwas geschieht.

**Rückfrage an den Betreiber (unverändert offen):**

> Sind G37–G40 und G73–G76 die Bildkennungen aus einer separaten Fotoliste,
> oder meinst du die Dateien p037–p040 und p073–p076?
>
> Und: Soll die Galerie wirklich nur noch **vier** Bilder enthalten? Aktuell
> sind es 15.

#### Nicht angefasst

Prioritäten 3 bis 6 wurden in diesem Lauf nicht bearbeitet — sie hängen
sämtlich an Zulieferungen (PDFs, Gastgartenfotos, Zielfarben, Bereichsnamen)
oder an fachlichen Belegen. Siehe Abschnitt 3.

**Ergänzend zu Priorität 5, fachlich offen und bewusst nicht als bestätigt
dargestellt:**

- Die Staffelung 2,50 € bis 31.12.2026 / **2,80 € ab 01.01.2027** stammt aus
  einer Angabe des Betriebs im Gespräch, nicht aus einer geprüften Quelle.
  Ebenso die Kinderbefreiung. Beides ist implementiert, aber
  **abgabenrechtlich nicht verifiziert** — vor dem Livegang durch den
  Steuerberater prüfen zu lassen. Code wurde deshalb nicht zurückgebaut,
  aber auch nicht als gesichert ausgewiesen.
- Regionale Produkte und Hendl-Haltung: Es liegen **keine** Belege vor.
  Entsprechend steht dazu nichts auf der Website. Für Aussagen dieser Art
  braucht es Lieferanten- oder Zertifikatsangaben vom Betrieb.

#### Ausgeführte Prüfungen

| Prüfung | Ergebnis |
| --- | --- |
| `npx tsc --noEmit` | ohne Befund |
| `npm run build` | erfolgreich, beide Gassenverkauf-Adressen im Manifest |
| ESLint auf den zwei geänderten Dateien | ohne Befund |
| `test-menue.mjs` | 37 bestanden, 0 gescheitert |
| `test-abgabe.mjs` | 65 bestanden, 0 gescheitert |

Keine Prüfung schreibt in die Datenbank. **Kein Zugriff auf die
Produktionsdatenbank in diesem Lauf** — weder lesend noch schreibend.

#### Nächste sichere Aktion

1. Die beiden Rückfragen oben beantworten lassen. **Bis dahin die Galerie
   nicht anfassen.**
2. Sobald die Antwort vorliegt: Zuordnung belegen, Zielzustand mit dem
   Betreiber abgleichen (4 oder 15 Bilder), erst dann ändern — und vorher
   wieder sichern.
3. Unabhängig davon möglich, sobald die Dateien kommen: PDFs für
   „Gassenkarte" und „Hendl-Spezialitäten" hochladen (Adminbereich, kein
   Code nötig).

### Nachtrag vom 20.10.2026: Gassenverkauf wird über eine PDF gepflegt

**Auftrag des Betriebs:** Auf `/admin/gassenverkauf` sollen nicht mehr
einzelne Gerichte gepflegt werden, sondern **eine PDF** hochgeladen werden,
die auf der öffentlichen Seite anklickbar und im Admin austauschbar ist.

**Umgesetzt:**

| Datei | Was |
| --- | --- |
| `components/menu-admin/CardUpload.tsx` (neu) | Upload für **eine** Karte: hochladen, ersetzen, ansehen, entfernen. Nutzt `/api/admin/karten` – es entsteht **kein zweiter Weg**, eine PDF abzulegen. |
| `app/admin/gassenverkauf/page.tsx` | zeigt jetzt den PDF-Upload als Hauptelement |
| `app/admin/gassenverkauf/gerichte/page.tsx` (neu) | der bisherige Gerichte-Editor, unverändert, als Unterseite |
| `app/restaurant/gassenverkauf/page.tsx` | PDF als Hauptelement; Gerichteliste nur noch als Rückfall |

**Warum der Gerichte-Editor bleibt:** Es ist noch **keine PDF hochgeladen**.
Würde die Liste jetzt verschwinden, wäre der Abschnitt auf der öffentlichen
Seite leer und die drei erfassten Gerichte wären nicht mehr erreichbar.
Deshalb: Die Website zeigt die PDF, **sobald** eine hinterlegt ist, und bis
dahin die bisherige Liste. **Gelöscht wurde nichts** – die drei
`MenuItem`-Einträge sind unberührt.

Der Editor konnte nicht einfach unter den Upload gesetzt werden: `MenuEditor`
bringt ein eigenes `<main>` und `<header>` mit, das hätte doppelte Kopfzeilen
und verschachteltes `<main>` ergeben. Daher die eigene Unterseite, verlinkt
von der Hauptseite.

**Serverseitige Prüfungen** (unverändert aus der bestehenden
Medienverwaltung): höchstens 4 MB, die Datei muss wirklich mit `%PDF-`
beginnen und nicht bloß so heißen, nur bekannte Kennungen statt freier
Pfade, eine neue Datei ersetzt die alte, „Entfernen" löscht nur die Datei und
nicht die Karte.

**Geprüft:** `tsc` ohne Befund · `npm run build` erfolgreich, alle drei
Routen im Manifest · ESLint auf den vier Dateien ohne Befund · die laufende
Entwicklungsinstanz liefert `/restaurant/gassenverkauf` mit 200 und zeigt
„Gassen", nicht mehr „Gäste".

**Kein Datenbankzugriff in diesem Schritt.** Die Zeile für die Karte
`gassenkarte` legt die Anwendung selbst an, sobald der Betrieb
`/admin/gassenverkauf` zum ersten Mal öffnet.

**Nächster Schritt für den Betrieb:** `/admin/gassenverkauf` öffnen, die PDF
hochladen – danach erscheint sie öffentlich und ersetzt die Gerichteliste.

### Nachtrag vom 20.10.2026: Seitenkopf auf der Gassenverkauf-Seite

**Ursache:** Es gibt **kein gemeinsames Layout**, das den Seitenkopf rendert.
`app/layout.tsx` setzt nur `<html>` und `<body>`; jede öffentliche Seite ruft
`<Navbar>` selbst auf. Die Gassenverkauf-Seite tat das **nie** – sie hatte
den Kopf nur als **Nebenwirkung** davon, dass die eingebettete Komponente
`PublicMenu` intern eine eigene `Navbar` rendert.

Als die hochgeladene Gassenkarte die Gerichteliste ersetzte, entfiel
`PublicMenu` – und mit ihr der Kopf. Gemessen: `/restaurant` und
`/restaurant/speisekarte` je **1** `<header>`, `/restaurant/gassenverkauf`
**0**.

**Behoben:**

| Datei | Änderung |
| --- | --- |
| `app/restaurant/gassenverkauf/page.tsx` | rendert `<Navbar section="restaurant" />` ausdrücklich; Hero-Abstand `pt-12/lg:pt-20` → `pt-28/lg:pt-36`, damit der absolut liegende Kopf nichts überdeckt |
| `components/PublicMenu.tsx` | neue Eigenschaft `embedded`: eingebettet kein zweiter Kopf und kein Kopf-Abstand |
| `components/Navbar.tsx` | Querverweis Restaurant ↔ Hotel in Desktop- und Mobilnavigation |

**Warum der Querverweis:** Von den Restaurantseiten führte **gar kein** Link
zum Hotel – auch nicht von `/restaurant`. Das betraf die ganze Website, nicht
nur diese Seite. Da Hotel und Wirtshaus ein Haus sind, war der Umweg über die
Startseite unnötig. **Diese Änderung wirkt auf alle Restaurant- und
Hotelseiten** – falls unerwünscht, ist sie in `components/Navbar.tsx` an zwei
Stellen wieder zu entfernen.

**Geprüft gegen die laufende Instanz:**

| Seite | Kopf | Navigation |
| --- | --- | --- |
| `/restaurant/gassenverkauf` | 1 | `/`, `/restaurant` (+ Anker), `/hotel` |
| `/restaurant` | 1 | `/hotel` |
| `/hotel` | 1 | `/restaurant` |

PDF weiterhin erreichbar: `/karten/gassenkarte` → 200, `application/pdf`,
155 278 Bytes. `tsc` ohne Befund, `npm run build` erfolgreich, ESLint ohne
neue Befunde (der eine Treffer in `Navbar.tsx:68` besteht unverändert in
`HEAD`).

Nicht angefasst: Adminbereich, PDF-Upload, Gerichte-Editor, Datenbank.

**Kleiner Nachtrag:** Die Schaltfläche „Tisch reservieren" trägt auf der
Gassenverkauf-Seite denselben Sandton wie „Gassenverkauf entdecken":
`#d8c39a` mit dunkler Schrift `#211f1b`, Hover `#eadbbd`. Auf dem grünen Hero
ging der grüne Knopf unter. `Navbar` hat dafür die Eigenschaft `accent`
(`"gruen"` ist Standard, `"sand"` setzt nur diese Seite); die Variante trägt
Hintergrund **und** Schriftfarbe, weil weiße Schrift auf dem hellen Sandton
unlesbar wäre. Dunkel auf `#d8c39a` erreicht 9,6:1. Alle anderen Seiten
bleiben grün mit weißer Schrift.

