# R1 – Reservierungen an Feiertagen am Montag: Analyse und Auswirkungen

Stand: 22.11.2026 · Status: **zur Entscheidung. Es ist nichts geändert.**

Vorläufige Vorgabe des Betreibers (22.11.2026): Reservierungen an Feiertagen sollen grundsätzlich möglich sein, sofern das Restaurant bzw. Hotel an diesem Tag geöffnet ist.

## 1. Heutiger Stand (A und Laravel identisch)

| Stelle | Verhalten |
|---|---|
| Formular (A: `components/ReservationWidget.tsx`, Laravel: `resources/js/reservation.js`, `components/reservation-widget.blade.php`) | Montag gesperrt, **außer** an einem der 13 österreichischen gesetzlichen Feiertage (fest und über den Ostersonntag berechnet). Hinweis „Montags ist unser Restaurant grundsätzlich geschlossen. An gesetzlichen Feiertagen ist eine Reservierung auch montags möglich.“ |
| Server (A: `app/api/reservations/route.ts` `isValidDate`, Laravel: `app/Domain/Restaurant/ReservationRules.php`) | **jeder** Montag wird abgelehnt: 400 „Das gewählte Datum ist nicht gültig. Montags ist das Restaurant geschlossen.“ |
| Folge | Ein Gast kann im Formular den Ostermontag wählen und alles ausfüllen und bekommt beim Absenden eine Fehlermeldung. |
| Hotel | **nicht betroffen.** Zimmerbuchungen kennen keinen Ruhetag, das Hotel ist täglich buchbar (Rezeption täglich 08:00–22:00). |

Betroffene Montage nach der Feiertagsliste des Formulars:

| Jahr | Feiertage am Montag |
|---|---|
| 2026 | 06.04. Ostermontag, 25.05. Pfingstmontag, 26.10. Nationalfeiertag |
| 2027 | 29.03. Ostermontag, 17.05. Pfingstmontag, 01.11. Allerheiligen |
| 2028 | 17.04. Ostermontag, 01.05. Staatsfeiertag, 05.06. Pfingstmontag, 25.12. Christtag |

## 2. Was „sofern geöffnet“ technisch bedeutet

Eine Quelle für Öffnungs- oder Schließtage gibt es heute **nicht**, weder in A noch in Laravel. Bekannt sind nur:
- die Regel „Montag Ruhetag“,
- die Öffnungszeiten als Text (`config/site.php`: „10:00 – 22:00 Uhr“).

Damit gibt es zwei Wege:

| Weg | Inhalt | Aufwand | Auswirkung |
|---|---|---|---|
| **1 – Regel übernehmen** | Der Server folgt dem Formular: Montag gesperrt, außer an den 13 gesetzlichen Feiertagen. Alle anderen Tage bleiben wie heute offen. | klein: eine Regel, Texte, Tests | Formular und Server stimmen überein. Ausnahmen (z. B. am 25.12. geschlossen) sind nicht abbildbar. |
| **2 – Schließtage pflegbar** | Wie Weg 1, dazu eine neue Liste „geschlossene Tage“ in der Verwaltung (Datum, Grund), die Formular und Server beide beachten | mittel: neue Tabelle, Verwaltungsseite, Formular lädt die Liste, Tests | Feiertage offen, einzelne Tage (Betriebsurlaub, 24.12. usw.) gezielt schließbar |

Empfehlung: **Weg 1 jetzt**, Weg 2 nur, wenn der Betrieb tatsächlich Schließtage außerhalb der Montage hat.

## 3. Was zu ändern wäre (Weg 1)

| Datei | Änderung |
|---|---|
| `app/Domain/Restaurant/ReservationRules.php` | Feiertagsberechnung wie im Formular (13 Feiertage, Ostern). `isValidDate`: Montag nur gültig, wenn Feiertag. |
| `app/Http/Controllers/Restaurant/ReservationController.php` | unverändert: Die Meldung „Montags ist das Restaurant geschlossen.“ gilt weiter für normale Montage. |
| `resources/js/reservation.js` | unverändert. Das Formular verhält sich schon so. Die Feiertagsliste sollte dieselbe sein wie am Server, deshalb wird sie im Test gegeneinander geprüft. |
| `tests/Feature/Restaurant/ReservationTest.php` | Der Fall „R1: Ostermontag wird abgelehnt“ wird zu „Ostermontag wird angenommen“. Neu kommen hinzu: normaler Montag abgelehnt, alle Feiertage 2026–2030 einzeln, Gleichheit der Feiertagslisten von Formular und Server. |
| `docs/FORTSCHRITT.md` | R1 wird zur gewollten Abweichung von A (D-Nummer). |

**Inhaltliche Texte** (Entscheidung des Betriebs, nicht technisch):

| Stelle | heute | Vorschlag |
|---|---|---|
| `config/site.php` `zeiten.ruhetag` (Fußzeile, Kontaktseite) | „Montag ist Ruhetag“ | „Montag ist Ruhetag (an Feiertagen geöffnet)“ |
| `resources/views/public/restaurant.blade.php` | „Montag Ruhetag“ | „Montag Ruhetag, an Feiertagen geöffnet“ |
| Formularhinweis | bleibt | – |

## 4. Weitere Auswirkungen

- **Tagesmenü:**
  - Es wird je Wochentag gepflegt, in der Verwaltung nur Dienstag bis Sonntag (`daily_menus.weekday`).
  - An einem geöffneten Feiertagsmontag gibt es **kein** Tagesmenü.
  - Zu entscheiden: kein Tagesmenü zeigen (Standard, ohne Änderung) oder Montag in der Verwaltung pflegbar machen (kleine Änderung).
- **Personal und Wareneinsatz:** Reservierungen am Feiertagsmontag kommen ab sofort tatsächlich an. Die Betriebsmail zur Reservierung (`RESERVATION_NOTIFICATION_EMAIL`) meldet sie wie jede andere.
- **Verwaltung:** Die Reservierungsliste zeigt den Tag normal, eine Anpassung ist nicht nötig.
- **Seitenvergleich mit A:**
  - Der Browsertest des Widgets bleibt gleich, weil das Formular sich nicht ändert.
  - Der Server weicht bewusst von A ab. Das wird dokumentiert.
- **Rechtstexte:** nicht betroffen. AGB und Stornobedingungen betreffen das Hotel.
- **Google-Unternehmensprofil, Lieferdienste:** außerhalb der Anwendung. Dort sollten die Öffnungszeiten gleich lauten.

## 5. Was der Betreiber entscheiden muss

1. Weg 1 oder Weg 2.
2. Gilt „geöffnet“ an **allen 13** gesetzlichen Feiertagen, oder gibt es Ausnahmen (z. B. 25.12., 1.1.)? Bei Ausnahmen braucht es Weg 2 oder eine feste Ausnahmeliste.
3. Wortlaut der Öffnungszeiten-Texte.
4. Tagesmenü am Feiertagsmontag: keines oder pflegbar.

Aufwand nach der Entscheidung: Weg 1 etwa ein halber Arbeitstag einschließlich Tests und Doku, Weg 2 etwa 1–2 Tage.
