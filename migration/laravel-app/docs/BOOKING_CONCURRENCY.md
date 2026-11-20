# Doppelbuchungsschutz: Isolationsstufe, Sperrstrategie, Transaktionsgrenzen

Stand: 20.11.2026, Etappe 2.
Code: [`app/Services/Hotel/BookingService.php`](../app/Services/Hotel/BookingService.php).
Tests: [`tests/Feature/Hotel/ConcurrentBookingTest.php`](../tests/Feature/Hotel/ConcurrentBookingTest.php).

## 1. Wie es die Quelle (A, PostgreSQL) löst

`lib/hotel/booking-service.ts` → `speichereBuchung()`:

1. Die Buchung läuft in **einer** Transaktion.
2. Die erste Anweisung ist `UPDATE hotel SET "updatedAt" = now() WHERE id = …`. Sie hält eine exklusive Zeilensperre auf der Hotelzeile bis zum Commit und serialisiert damit alle Buchungsversuche des Hauses.
3. Unter der Sperre wird die Verfügbarkeit vollständig neu berechnet (`searchStay`). PostgreSQL arbeitet standardmäßig mit READ COMMITTED: Jede Abfrage sieht alle bis dahin festgeschriebenen Buchungen.
4. Danach werden Gast, Buchung, Zimmer, Nächte und Extras geschrieben.

Die Verwaltung (`lib/hotel/operator-booking.ts`) verwendet dieselbe Sperre.

## 2. Umsetzung in MySQL 8 (InnoDB)

| Punkt | Umsetzung | Begründung |
|---|---|---|
| Speicher-Engine | InnoDB (für alle Tabellen erzwungen, `config/database.php`) | Zeilensperren und Transaktionen |
| **Isolationsstufe** | **READ COMMITTED**, gesetzt mit `SET TRANSACTION ISOLATION LEVEL READ COMMITTED` unmittelbar vor **jedem** Transaktionsversuch | Entspricht PostgreSQL. Jede Abfrage unter der Sperre liest den neuesten festgeschriebenen Stand. Der MySQL-Standard REPEATABLE READ würde mit einem Schnappschuss arbeiten. Er würde hier zwar ebenfalls funktionieren, weil der Schnappschuss erst mit der ersten nicht sperrenden Abfrage *nach* der Sperre entsteht. Das wäre aber eine stille Abhängigkeit von der Reihenfolge. |
| **Sperre** | `SELECT … FROM hotels WHERE id = ? FOR UPDATE` als **erste** Anweisung der Transaktion (`Hotel::lockedForBooking`) | Exklusive Zeilensperre bis COMMIT/ROLLBACK, gleiche Serialisierung wie in der Quelle. Anders als dort wird `hotels.updated_at` **nicht** beschrieben, weil die Änderung fachlich bedeutungslos wäre. |
| Sperrumfang | eine Zeile je Hotel | Es gibt ein Haus mit 17 Zimmern. Buchungen werden nacheinander abgearbeitet, das dauert je Buchung nur Millisekunden. |
| Neuprüfung | `StaySearchService::search()` vollständig unter der Sperre: Belegungen, Sperren, Preise, Aktionen, Kurtaxe | Kein Wert aus der vorherigen Suche oder aus dem Browser wird übernommen. |
| Deadlock / Lock-Timeout | bis zu 3 Versuche bei MySQL-Fehler 1213/1205 bzw. SQLSTATE 40001. Jeder Versuch setzt die Isolationsstufe neu. | Die Transaktion ist vollständig zurückgerollt und kann gefahrlos wiederholt werden. |
| Buchungsnummer | bis zu 5 Versuche bei Unique-Verletzung (`bookings.booking_number`) | In MySQL rollt ein Unique-Fehler nur die eine Anweisung zurück. In PostgreSQL hätte er die gesamte Transaktion abgebrochen, dort greift die Wiederholung der Quelle tatsächlich nicht. |

## 3. Transaktionsgrenzen

```
BookingController (POST /api/hotel/buchung)
  ├─ Rate-Limit je Aufrufer               ─┐
  ├─ Eingaben prüfen (Zeitraum, Gast)       │ außerhalb der Transaktion,
  ├─ Rate-Limit je E-Mail-Adresse           │ keine Schreibzugriffe auf
  └─ BookingService::create                 │ Buchungsdaten
       ├─ Zustimmungen, Bettart, Vergangenheit
       ├─ Preis-Kontext laden
       ├─ Kartengarantie prüfen (beim Anbieter, Etappe 5) ─┘
       │
       ├─ BEGIN  (READ COMMITTED) ──────────────────────────────┐
       │    SELECT hotels … FOR UPDATE   ← Sperre               │
       │    Verfügbarkeit + Preis neu berechnen                 │
       │    Preisvergleich (expectedTotal)        → 409, ROLLBACK
       │    Gast suchen/anlegen                                 │ eine
       │    Wiederholung erkennen (10 min)        → bestehende  │ Transaktion
       │    Karte nicht doppelt verwendet         → 409         │
       │    Stornobedingungen einfrieren, Hash-Vergleich → 409  │
       │    INSERT bookings, booking_rooms, booking_room_nights,│
       │           booking_room_guests, booking_extras          │
       ├─ COMMIT ───────────────────────────────────────────────┘
       │
       └─ Ereignis BookingPlaced (nach dem Commit)
            → Bestätigungsmail (Etappe 8), Kanalmeldung (Etappe 7)
```

Jeder Fehler innerhalb der Klammer, ob fachlich (`HttpError`) oder technisch, führt zu einem vollständigen ROLLBACK. Es bleiben weder Buchung noch Gast oder Nächte zurück. Belegt durch `BookingFlowTest::fehler_waehrend_der_buchung_rollt_alles_zurueck`.

## 4. Tests mit echter Nebenläufigkeit

Jeder Buchungsversuch läuft in einem **eigenen PHP-Prozess mit eigener MySQL-Verbindung** ([`tests/Concurrency/book-worker.php`](../tests/Concurrency/book-worker.php)). Alle Prozesse bauen zuerst ihre Verbindung auf, melden sich bereit und starten dann über ein gemeinsames Startsignal im selben Moment. Nach jedem Test wird geprüft, dass es **keine Überbuchung** gibt: Alle wirksamen Belegungen müssen sich auf verschiedene geeignete Zimmer verteilen lassen, und je Kategorie und Nacht darf es nicht mehr Belegungen als freie Zimmer geben.

| Test | Lage | Erwartet | Ergebnis |
|---|---|---|---|
| `zwei_gleichzeitige_buchungen_fuer_das_letzte_zimmer` | 2 Prozesse, dasselbe letzte Zimmer, gleicher Zeitraum | 1 × 201, 1 × 409 | bestanden |
| `acht_gleichzeitige_buchungen_fuer_das_letzte_zimmer` | 8 Prozesse | 1 × 201, 7 × 409 | bestanden |
| `mehrere_gaeste_identische_daten_genau_so_viele_wie_zimmer` | 6 Prozesse, 3 freie Zimmer | 3 × 201, 3 × 409 | bestanden |
| `ueberlappende_aufenthalte_auf_dem_letzten_zimmer` | Aufenthalte, die sich um eine Nacht überschneiden | 1 × 201, 1 × 409 | bestanden |
| `unterschiedliche_zeitraeume_auf_dem_letzten_zimmer_gehen_beide` | Abreisetag des einen ist Anreisetag des anderen | 2 × 201 | bestanden |
| `unterschiedliche_zimmer_gleichzeitig_gehen_beide` | letztes EZ und letztes DZ gleichzeitig | 2 × 201 | bestanden |
| `gleiche_anfrage_gleichzeitig_zweimal_ergibt_eine_buchung` | dieselbe Anfrage zweimal gleichzeitig | 1 Buchung, 1 × `duplicate: true` | bestanden |
| `wartet_auf_die_sperre_und_prueft_danach_neu` | Eine fremde Transaktion hält die Sperre und bucht das letzte Zimmer. Der Prozess muss **warten** (≥ 1,4 s) und danach ablehnen. | 409, gewartet | bestanden |
| `rollback_einer_fremden_transaktion_gibt_das_zimmer_frei` | Die fremde Transaktion rollt zurück. | Der Prozess bucht danach erfolgreich. | bestanden |

**Gegenprobe:** Mit vorübergehend entfernter Sperre buchten **8 von 8** Prozessen das letzte Zimmer, und 3 der 4 geprüften Tests schlugen fehl. Die Tests erkennen eine Doppelbuchung also zuverlässig. Die Sperre ist wiederhergestellt; die Tests liefen danach viermal hintereinander mit 9 von 9 grün.

## 5. Bekannte Eigenheit, aus der Quelle übernommen

Wird dieselbe Anfrage für das **letzte** freie Zimmer zweimal abgeschickt, bekommt der zweite Versuch **409 „nicht mehr verfügbar“** statt der bestehenden Buchung. Grund: Die Quelle prüft die Verfügbarkeit **vor** der Wiederholungserkennung. Die Reihenfolge ist unverändert übernommen. Eine Doppelbuchung entsteht dabei nicht, der Gast sieht aber eine missverständliche Meldung. Eine Änderung wäre eine Abweichung von A und braucht eine Freigabe.

## 6. Voraussetzungen beim Hoster

- MySQL ≥ 8.0.16 mit InnoDB
- Das Recht, `SET TRANSACTION ISOLATION LEVEL` auszuführen. Das ist bei jedem MySQL-Benutzer möglich und braucht keine besonderen Rechte.
- `innodb_lock_wait_timeout` beim Standard (50 s) oder höher. Ein Buchungsversuch wartet höchstens so lange auf die Sperre.
