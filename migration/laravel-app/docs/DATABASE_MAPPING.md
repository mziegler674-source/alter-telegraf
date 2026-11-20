# Datenbank-Mapping PostgreSQL → MySQL

Quelle: `prisma/contract.prisma` des inneren Klons A @ `acb5aae`, Contract-Hash `81680afa…` (= `9d59143b…` + Migration `20261020T1227_card_metadata`).
Ziel: MySQL 8.0.16+ (getestet mit 8.4), InnoDB, `utf8mb4_0900_as_cs`.
Laravel-Migrationen: `database/migrations/2026_11_20_1000xx_*.php`.

> **Offen vor jeder Datenübernahme:** Steht der Produktionsmarker auf `81680afa` oder noch auf `9d59143b`? Bei `9d59143b` fehlen in der Quelle die Spalten `card_brand` und `card_last4`. Sie werden dann als NULL übernommen. Die Prüfung ist ein eigener Freigabeschritt, siehe MIGRATION_MASTERPLAN.md.

## 1. Benennung

| Quelle | Ziel | Regel |
|---|---|---|
| Schemas `public` und `hotel` | eine Datenbank | Es gibt keine Namenskollisionen, ein Präfix ist daher nicht nötig. |
| Tabelle `bookingRoom` | `booking_rooms` | snake_case, Plural (Laravel-Konvention) |
| Spalte `checkIn` | `check_in` | deterministisch über `Str::snake()` |
| `public.user` | `users` | |
| `hotel.inventory` | `inventories` | |
| CHECK-Namen, z. B. `booking_dates_ordered` | unverändert | Beide Schemata bleiben dadurch vergleichbar. |

### Tabellenzuordnung (34 Tabellen)

| PostgreSQL | MySQL | PostgreSQL | MySQL |
|---|---|---|---|
| public.restaurant | restaurants | hotel.ratePlan | rate_plans |
| public.user | users | hotel.ratePrice | rate_prices |
| public.dailyMenu | daily_menus | hotel.inventory | inventories |
| public.menuTemplate | menu_templates | hotel.promotion | promotions |
| public.menuItem | menu_items | hotel.promotionRoomType | promotion_room_types |
| public.menuCard | menu_cards | hotel.promotionRatePlan | promotion_rate_plans |
| public.reservation | reservations | hotel.serviceItem | service_items |
| public.emailLog | email_logs | hotel.channelMapping | channel_mappings |
| hotel.hotel | hotels | hotel.roomBlock | room_blocks |
| hotel.hotelUser | hotel_users | hotel.guest | guests |
| hotel.roomType | room_types | hotel.booking | bookings |
| hotel.room | rooms | hotel.bookingRoom | booking_rooms |
| hotel.amenity | amenities | hotel.bookingRoomNight | booking_room_nights |
| hotel.roomTypeAmenity | room_type_amenities | hotel.bookingRoomGuest | booking_room_guests |
| hotel.roomTypeImage | room_type_images | hotel.bookingExtra | booking_extras |
| hotel.cancellationPolicy | cancellation_policies | hotel.paymentEvent | payment_events |
| hotel.cancellationRule | cancellation_rules | hotel.syncJob | sync_jobs |

Dazu kommen die Laravel-Systemtabellen: `migrations`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`.

## 2. Datentypen

| PostgreSQL (Codec) | MySQL | Bemerkung |
|---|---|---|
| `int4` SERIAL | `INT UNSIGNED AUTO_INCREMENT` | Die IDs bleiben bei der Übernahme erhalten. Danach wird `AUTO_INCREMENT` auf max(id)+1 gesetzt. |
| `int4` (FK) | `INT UNSIGNED` | |
| `text` (Name, Code, E-Mail, Slug) | `VARCHAR(255)` | Indizierbar. **Vor der Übernahme** `max(length())` je Spalte prüfen, siehe MIGRATION_TESTPLAN. |
| `text` (Beschreibung, Notiz, Fehlertext) | `TEXT` | |
| `numeric(10,2)` / `(5,2)` / `(9,6)` | `DECIMAL` mit gleicher Genauigkeit | **Nie FLOAT oder DOUBLE.** Im Model als `decimal:n` gecastet, wird also als String gelesen. |
| `timestamptz` | `DATETIME(6)` in **UTC** | Die Verbindung erzwingt `time_zone = '+00:00'`, App-Zeitzone ist UTC. Europe/Vienna gilt nur für Fachlogik und Anzeige. |
| `date` | `DATE` | Reines Kalenderdatum ohne Zeitzone, z. B. An- und Abreise |
| `time` | `TIME` | Check-in-Zeiten des Hotels |
| `boolean` | `TINYINT(1)` | |
| `json` | `JSON` | |
| `bytea` | `MEDIUMBLOB` (bis 16 MB) | Bilder ≤ 6 MB, PDFs ≤ 4 MB. **`max_allowed_packet` des Hosters muss ≥ 8 MB sein.** |
| Enums (als `text` gespeichert) | `VARCHAR(32)` + PHP-Enum-Cast | Wie in der Quelle ohne DB-Enum. Ein neuer Wert braucht keine Migration. Geprüft wird über den Cast im Model. |

### Zeitstempel-Semantik

- `created_at` hat den Default `CURRENT_TIMESTAMP(6)`.
- `updated_at` bleibt **NULL bis zur ersten Änderung**. Das entspricht der Quelle, wo „updatedAt IS NULL“ als Nachweis „nie geändert“ dient. Umgesetzt ist das über das Trait `SetsUpdatedAtOnlyOnChange`, denn Laravel würde `updated_at` sonst schon beim Anlegen setzen.
- Tabellen ohne `updated_at` (z. B. `guests`, `rooms`) setzen `UPDATED_AT = null`.
- `payment_events` hat nur `processed_at`.

## 3. Abweichungen MySQL ↔ PostgreSQL und ihre Behandlung

| # | Thema | PostgreSQL | MySQL-Lösung | Test |
|---|---|---|---|---|
| A1 | **Teilindex** `ratePrice_base_unique` (`WHERE date IS NULL`) | Teilindex | Gespeicherte Spalte `date_key = COALESCE(date,'1000-01-01')` mit Unique-Index `(rate_plan_id, room_type_id, date_key, occupancy)`. Er ersetzt **beide** Unique-Regeln der Quelle. | `SchemaTest::nur_ein_grundpreis_je_belegung_trotz_null_datum` |
| A2 | **Groß/Klein-Schreibung** in Unique und Vergleich | `text` ist case-sensitiv | Kollation `utf8mb4_0900_as_cs` für Datenbank und Verbindung. Die MySQL-Standardkollation `…_ai_ci` würde z. B. `Alter-Telegraf` und `alter-telegraf` als Duplikat werten. | `SchemaTest::eindeutigkeit_ist_gross_klein_sensitiv_wie_postgresql` |
| A3 | **Doppelbuchungsschutz** | `UPDATE hotel SET updatedAt` als Zeilensperre bis zum Commit, danach Verfügbarkeit erneut prüfen | `Hotel::lockedForBooking()` mit `SELECT … FOR UPDATE` auf die Hotelzeile in der Transaktion, Isolationsstufe **READ COMMITTED** für die Buchungstransaktion. Ohne diese Stufe würde MySQLs Standard REPEATABLE READ einen älteren Schnappschuss lesen. Die Quelle beschreibt `hotel.updatedAt` bei jeder Buchung. Laravel tut das nicht, weil die Spalte fachlich nichts bedeutet. | `ConcurrentBookingTest` (9 Tests, echte Parallelprozesse), siehe BOOKING_CONCURRENCY.md |
| A4 | CHECK-Constraints | erzwungen | erzwungen ab MySQL 8.0.16; alle 17 mit Originalnamen | `SchemaTest::alle_17_check_constraints_sind_vorhanden`, `check_constraints_werden_durchgesetzt` |
| A5 | CHECK mit Booleschem `<>` (`promotion_exactly_one_discount`) | boolesch | `(a > 0) <> (b IS NOT NULL AND b > 0)`, in MySQL als 0/1 gleichwertig | `SchemaTest::check_constraints_werden_durchgesetzt` |
| A6 | NULL in zusammengesetzten Unique-Regeln, z. B. `(external_channel, external_booking_id)` | NULL gilt als verschieden | ebenso, gleiches Verhalten | – |
| A7 | `ON DELETE NO ACTION` | am Statement-Ende geprüft | `RESTRICT`, sofort geprüft. Die Quelle nutzt keine verzögerten Prüfungen, daher gleichwertig. | `SchemaTest::fremdschluessel_regeln_wie_in_der_quelle` |
| A8 | Mehrere CASCADE-Pfade auf `booking_extras` | erlaubt | in MySQL ebenfalls erlaubt | – |
| A9 | `reservation.reservationDate` | `timestamptz` | `DATETIME(6)` UTC, bewusst nicht DATE, wie in der Quelle | – |
| A10 | JSON-Spalten `cancellation_policy_snapshot`, `payload` | `json` (Text erhalten) | `JSON` (normalisiert, Schlüsselreihenfolge kann sich ändern) | Etappe 10: Inhaltsvergleich semantisch, nicht textuell |
| A11 | Leerstring vs. NULL | unterschieden | unterschieden (Strict Mode) | – |

## 4. Fremdschlüssel (45)

| Regel | Anzahl | Fälle |
|---|---|---|
| CASCADE | 33 | alle Kinder von `restaurants`, `hotels`, `room_types`, `bookings`, `booking_rooms`, `promotions`, `rate_plans` (Preise), `cancellation_policies` (Regeln), `amenities`, `rooms` (Sperren) |
| RESTRICT | 6 | `rooms.room_type_id`, `bookings.hotel_id`, `bookings.guest_id`, `booking_rooms.room_type_id`, `booking_room_guests.guest_id`, `booking_extras.service_item_id` |
| SET NULL | 6 | `rate_plans.cancellation_policy_id`, `channel_mappings.rate_plan_id`, `sync_jobs.booking_id`, `payment_events.booking_id`, `booking_rooms.room_id`, `booking_rooms.rate_plan_id` |

Bewusst **ohne** Fremdschlüssel, wie in der Quelle: `email_logs.subject_type/subject_id` und `sync_jobs.room_type_id`.

## 5. CHECK-Constraints (17)

`menuItem_price_nonneg`, `roomType_occupancy_sane`, `room_maxOccupancy_positive`, `cancellationPolicy_noShow_range`, `cancellationRule_percent_range`, `ratePrice_occupancy_positive`, `ratePrice_amount_nonneg`, `inventory_booked_within_allotment`, `promotion_percent_range`, `promotion_amount_positive`, `promotion_exactly_one_discount`, `roomBlock_dates_ordered`, `syncJob_attempts_positive`, `booking_dates_ordered`, `bookingRoom_dates_ordered`, `bookingRoomNight_amount_nonneg`, `bookingExtra_quantity_positive`.

## 6. Enums (13)

| Enum | Werte |
|---|---|
| MenuKind | SPEISEKARTE, GAESTEVERKAUF |
| BookingStatus | INQUIRY, PENDING, CONFIRMED, CHECKED_IN, CHECKED_OUT, CANCELLED, NO_SHOW |
| BookingSource | WEBSITE, PHONE, EMAIL, WALK_IN, MANUAL, BOOKING_COM, EXPEDIA, AIRBNB, OTHER |
| PricingMode | PER_ROOM, PER_PERSON |
| MealPlan | ROOM_ONLY, BREAKFAST, HALF_BOARD, FULL_BOARD |
| ServiceUnit | PER_STAY, PER_NIGHT, PER_DAY, PER_PERSON, PER_PERSON_NIGHT |
| RoomStatus | CLEAN, DIRTY, INSPECTED, OUT_OF_SERVICE |
| BedType | EINZELBETT, DOPPELBETT, ZWEI_EINZELBETTEN, DOPPELBETT_PLUS_ZWEI, DREI_BETTEN |
| CancellationBasis | PERCENT_OF_TOTAL, FIRST_NIGHT, FIXED_AMOUNT |
| PromotionType | BASIC, EARLY_BOOKER, LAST_MINUTE |
| PromotionChannel | PUBLIC, MOBILE |
| PaymentStatus | NOT_REQUIRED, PENDING, VERIFIED, AUTHORIZED, CHARGED, FAILED, CANCELLED |
| PaymentMethod | PAY_AT_HOTEL, CARD_GUARANTEE |

Textfelder mit festen Werten ohne Enum in der Quelle, im Ziel ebenfalls als Text:
- `users.role`: admin, employee
- `reservations.status`: Standard NEW
- `email_logs.status`: SENT, FAILED, SKIPPED
- `channel_mappings.sync_status`: UNVERIFIED, CONFIRMED, DISABLED
- `sync_jobs.direction`, `sync_jobs.operation`, `sync_jobs.status`

## 7. Nicht übernommen

- Prisma-Marker und -Ledger (`prisma_contract.*`): Sie werden durch die Laravel-Tabelle `migrations` ersetzt.
- Spalten aus B (`priceSnapshot`, Tabelle `auditLog`): Sie gehören nicht zum Referenzstand, siehe FORTSCHRITT.md, optionale Erweiterungen.
