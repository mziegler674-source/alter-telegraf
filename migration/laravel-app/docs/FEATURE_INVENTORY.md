# Feature-Inventar Alter Telegraf

Quelle: innerer Klon A @ `acb5aae`. Ermittelt aus 33 Seiten, 31 Route-Handlern, `lib/` und `prisma/contract.prisma`.
Status nach [FORTSCHRITT.md](FORTSCHRITT.md): OFFEN · IN ARBEIT · IMPLEMENTIERT · GETESTET · ABGENOMMEN. Stand: 22.11.2026.

ABGENOMMEN vergibt nur der Betreiber. Etappe 1 und 2 sind abgenommen, die Zeilen dort tragen den technischen Nachweis.

Spaltenkürzel: **Quelle** = aktuelle Implementierung, **Laravel** = geplante Implementierung, **Abh.** = Abhängigkeiten.

## A. Querschnitt

| # | Funktion | Beschreibung | Quelle | Laravel | Abh. | Testanforderungen | Status |
|---|---|---|---|---|---|---|---|
| A1 | Admin-Anmeldung | E-Mail und Passwort, einheitliche Fehlermeldung, Zeitausgleich bei unbekannter Adresse | `app/api/auth/login/route.ts`, `app/login/page.tsx` | `LoginController`, `LoginRequest`, `auth/login.blade.php` | `users` | Erfolg, falsches Passwort, unbekannte Adresse, Schreibweise, Hash aus der Quelle | GETESTET |
| A2 | Login-Missbrauchsschutz | 10 Versuche je IP, 5 je Konto in 10 min, 429 + Retry-After | `lib/rate-limit.ts` (je Instanz) | Laravel `RateLimiter` (global über die Datenbank) | Cache | Beide Grenzen, anderer Aufrufer unberührt | GETESTET |
| A3 | Sitzung | 7 Tage, HttpOnly, SameSite=Lax, Secure in Produktion | JWT (`jose`) im Cookie `session` | Laravel-Sitzung in der DB, verschlüsselt | `sessions` | Cookie-Flags, neue Sitzungs-ID nach Login | GETESTET (ohne Secure) |
| A4 | Abmeldung | Sitzung beenden, nach `/login` | `app/api/auth/logout/route.ts` | `LoginController@logout` | – | Sitzung ungültig | GETESTET |
| A5 | Rollen | admin, employee; unbekannte Rolle unberechtigt; Hotel nur admin | `lib/admin-api.ts`, `app/admin/**/layout.tsx` | Middleware `role:` | `users.role` | Alle Kombinationen, Seite und JSON | GETESTET |
| A6 | Admin-Konto einrichten | Anlegen, Passwort neu, umbenennen; Passwort nie im Repo | `scripts/create-admin.mjs` | `php artisan admin:create` | `users`, `restaurants` | Alle Abbruchfälle, kein Überschreiben | GETESTET |
| A7 | Testdatenbank-Schutz | Abbruch bei falscher DB | `scripts/testdb-guard.mjs` u. a. | `DatabaseGuard` + `TestCase` | – | Unsichere Konfigurationen | GETESTET |
| A8 | SEO-Grundlage | Titelvorlage, Beschreibung, Canonical, Open Graph, robots | `app/layout.tsx`, `lib/site.ts` | `layouts/base.blade.php`, `config/site.php` | `APP_URL` | Metadaten je Seite | GETESTET (Etappe 3, PageParityTest) |
| A9 | Sitemap, robots.txt | Domain aus `NEXT_PUBLIC_SITE_URL` | `app/sitemap.ts`, `app/robots.ts` | Controller, Domain aus `APP_URL` | – | Inhalt, Domain | GETESTET (Etappe 3, SeoAndFilesTest) |
| A10 | Fehlerseiten | 404, Fehlerseite | `app/not-found.tsx`, `app/error.tsx` | `resources/views/errors/*` | – | Statuscodes, kein Stacktrace in Produktion | GETESTET (404/500 ohne Interna, Etappe 9) |
| A11 | Geldbeträge | exakte Dezimalrechnung | `lib/money.ts` | `App\Support\Money` (BCMath) | bcmath | Rundung wie in der Quelle, Summen | GETESTET (Etappe 2) |
| A12 | Zeit/Zeitzone | Europe/Vienna für Fachlogik, Kalendertage | `lib/hotel/time.ts`, Temporal | Carbon, `config('site.timezone')` | – | Sommer- und Winterzeit, Fristen um Mitternacht | GETESTET (Etappe 2) |

## B. Öffentliche Website

| # | Funktion | Quelle | Laravel | Testanforderungen | Status |
|---|---|---|---|---|---|
| B1 | Startseite | `app/page.tsx` | Blade | Laden, Mobil/Desktop, Metadaten | GETESTET (Etappe 3) |
| B2 | Hotelseite mit Zimmerpräsentation | `app/hotel/page.tsx`, `components/hotel/RoomPresentation.tsx` | Blade + Alpine | Zimmer aus DB, Bilder, Ausstattung | GETESTET (Etappe 3) |
| B3 | Zimmerbild-Auslieferung | `app/hotel/zimmerbild/[id]/route.ts` | Controller, Binärantwort | Content-Type, Cache, 404 | GETESTET (Etappe 3, SeoAndFilesTest) |
| B4 | Restaurantseite inkl. Tagesmenü, Reservierungswidget | `app/restaurant/page.tsx`, `components/ReservationWidget.tsx` | Blade + Alpine | Tagesmenü, Formular | GETESTET (Etappe 3) |
| B5 | Speisekarte | `app/restaurant/speisekarte/page.tsx`, `components/PublicMenu.tsx` | Blade | Einträge, Reihenfolge | GETESTET (Etappe 3) |
| B6 | Gassenverkauf | `app/restaurant/gassenverkauf/page.tsx`, `components/DeliveryLinks.tsx` | Blade | Einträge, Lieferlinks | GETESTET (Etappe 3) |
| B7 | Speisekarten-PDF | `app/karten/[slug]/route.ts`, `lib/menu/cards.ts` | Controller | PDF, 404, Größe | GETESTET (Etappe 3) |
| B8 | Frühstücksseite mit Galerie | `app/fruehstueck/page.tsx`, `lib/fruehstueck.ts` | Blade | Bilder | GETESTET (Etappe 3) |
| B9 | Kontakt mit Karte | `app/kontakt/page.tsx`, `components/GoogleMap.tsx` | Blade; Karte erst nach Zustimmung, wie in der Quelle | Ohne Zustimmung kein Google-Aufruf | GETESTET (Etappe 3, kein Google-Aufruf vor dem Klick) |
| B10 | Impressum, Datenschutz, AGB | `app/impressum`, `app/datenschutz`, `app/agb` | Blade, **Inhalt wörtlich** | Textgleichheit mit der Quelle | GETESTET (Etappe 3, Text wörtlich) |
| B11 | Stornobedingungen | `app/stornobedingungen/page.tsx` | Blade, Staffel aus der DB | Gleiche Aussagen wie in der Quelle | GETESTET (Etappe 3) |
| B12 | Navigation, Footer | `components/Navbar.tsx`, `SiteFooter.tsx`, `LegalShell.tsx` | Blade-Partials | Links, mobiles Menü | GETESTET (Etappe 3; L1 behoben 22.11.) |
| B13 | Dauerhafte Weiterleitungen (301) `/restaurant/gaesteverkauf` → `/restaurant/gassenverkauf`, `/admin/gaesteverkauf` → `/admin/gassenverkauf` | `next.config.ts` (redirects) | Routen in `routes/public.php` (308, Query bleibt) | Status 301, Ziel | GETESTET (308 wie Next.js, LegacyRedirectTest) |

## C. Hotel – Buchung

| # | Funktion | Quelle | Laravel | Abh. | Testanforderungen | Status |
|---|---|---|---|---|---|---|
| C1 | Verfügbarkeitssuche | `lib/hotel/availability.ts`, `inventory.ts`, `/api/hotel/verfuegbarkeit` | `AvailabilityService` | Zimmer, Sperren, Buchungen, Inventar | Sperren, Belegung, Bettart, max_occupancy | GETESTET (Etappe 2) |
| C2 | Zimmerzuteilung | `lib/hotel/allocation.ts` | `RoomAllocator` | Zimmer | Bettart passt, keine Überbelegung | GETESTET (Etappe 2) |
| C3 | Preisberechnung | `lib/hotel/pricing.ts`, `rate-calendar.ts` | `PricingService` | Raten, Tagespreise, Grundpreis | Grund- vs. Tagespreis, Belegung, Rundung | GETESTET (Etappe 2) |
| C4 | Kurtaxe | `lib/hotel/city-tax.ts` | `CityTaxCalculator` | – | Unverändert gegenüber der Quelle | GETESTET (Etappe 2) |
| C5 | Aktionen und Aktionscode | `lib/hotel/promotions.ts` | `PromotionService` | Promotions | Fenster, Code, Prozent/Betrag, Kombination | GETESTET (Etappe 2) |
| C6 | Buchungsstrecke | `app/hotel/buchen/page.tsx`, `/api/hotel/buchung`, `lib/hotel/booking-service.ts` | `BookingController`, `CreateBookingAction` | C1–C5, Gast | Erfolg, ungültige Daten, nicht verfügbar | GETESTET (Endpunkt Etappe 2, Blade-Seite Etappe 3) |
| C7 | Doppelbuchungsschutz | Sperre der Hotelzeile in der Transaktion | `lockForUpdate`, READ COMMITTED | InnoDB | **Zwei echte gleichzeitige Verbindungen**, Rollback | GETESTET (Etappe 2) |
| C8 | Buchungsnummer | `lib/hotel/booking-number.ts` | `BookingNumberGenerator` | Unique | Format, Eindeutigkeit | GETESTET (Etappe 2) |
| C9 | Gastdaten-Prüfung, Länderliste | `lib/hotel/guest-validation.ts`, `countries.ts` | Form Request + Regeln | – | Feldfehler wie in der Quelle | GETESTET (Etappe 2) |
| C10 | Zustimmungsnachweis AGB/Storno | `lib/hotel/consent.ts` | `ConsentService` | – | Text und Version wie in der Quelle | GETESTET (Etappe 2) |
| C11 | Stornierung und Gebühr | `lib/hotel/cancellation.ts` | `CancellationService` | Richtlinie, Schnappschuss | Fristen, Basis, Schnappschuss maßgeblich | GETESTET (Etappe 2) |
| C12 | No-Show | Richtlinie `no_show_fee_percent` | ebenda | – | 100 %-Regel laut Daten | GETESTET (Etappe 2) |
| C13 | Erfassung durch den Betrieb | `lib/hotel/operator-booking.ts` | `OperatorBookingAction` | C7 | Gleiche Sperre wie C7 | GETESTET (Etappe 4, HotelBookingsApiTest) |

## D. Zahlung (Kartengarantie)

| # | Funktion | Quelle | Laravel | Testanforderungen | Status |
|---|---|---|---|---|---|
| D1 | Garantie je Rate (`card_guarantee_required`) | `lib/hotel/payment/guarantee.ts` | `GuaranteeService` | Aus, wenn Schlüssel fehlen | GETESTET (Testanbieter) |
| D2 | SetupIntent, nur Hinterlegung, **keine Zahlung** | `lib/hotel/payment/stripe.ts`, `/api/hotel/zahlung/setup` | Stripe-PHP-SDK | Erfolg, Fehlschlag, 3-D Secure (Testmodus) | GETESTET (Testanbieter; echtes Testkonto BLOCKIERT) |
| D3 | Kartenprüfung vor Buchung, Wiederverwendung verhindern | `verifyCardSetup`, `assertCardNotReused` | ebenda | Fehlgeschlagene Prüfung → keine Buchung | GETESTET (Testanbieter) |
| D4 | Spätere Belastung (Storno/No-Show) nur nach Regel | `chargeDecision`, `evaluateChargeBasis` | ebenda | Nur bei zulässiger Grundlage | GETESTET (Testanbieter) |
| D5 | Webhook mit Signatur und Idempotenz | `/api/zahlung/webhook`, `stripe-webhook.ts` | `StripeWebhookController` | Ungültige Signatur, doppeltes Ereignis, 6 Ereignistypen | GETESTET |
| D6 | Schutz vor Live-Schlüssel ohne `STRIPE_ALLOW_LIVE` | `lib/hotel/payment/index.ts` | `config/services.php` + Prüfung | `sk_live_` abgewiesen | GETESTET |
| D7 | Kartenmarke und letzte 4 Ziffern speichern | `card_metadata` | `bookings.card_brand/last4` | Kein Ablaufdatum gespeichert | GETESTET |

## E. Hotel-Verwaltung

| # | Funktion | Quelle (Seite / API) | Status |
|---|---|---|---|
| E1 | Übersicht | `/admin/hotel` | GETESTET (Etappe 4) |
| E2 | Buchungen: Liste, Detail, Anlage, Status, Storno, Gebührenvorschau | `/admin/hotel/buchungen`, `/api/admin/hotel/buchungen` | GETESTET (Etappe 4) |
| E3 | Belegungskalender, Zimmersperren | `/admin/hotel/kalender`, `/api/admin/hotel/kalender` | GETESTET (Etappe 4) |
| E4 | Gäste | `/admin/hotel/gaeste`, `/api/admin/hotel/gaeste` | GETESTET (Etappe 4) |
| E5 | Zimmer (Bettart/Belegung nur Anzeige) | `/admin/hotel/zimmer`, `/api/admin/hotel/zimmer` | GETESTET (Etappe 4) |
| E6 | Zimmerarten und Bilder (Upload ≤ 6 MB) | `/admin/hotel/zimmerarten[/bilder]`, `/api/admin/hotel/zimmerarten`, `/zimmerbilder` | GETESTET (Etappe 4) |
| E7 | Ausstattung und Zuordnung | `/admin/hotel/ausstattung`, `/api/admin/hotel/ausstattung[/zuordnung]` | GETESTET (Etappe 4) |
| E8 | Grundpreise | `/admin/hotel/preise`, `/api/admin/hotel/preise` | GETESTET (Etappe 4) |
| E9 | Preiskalender (Tagespreise) | `/admin/hotel/preiskalender`, `/api/admin/hotel/preiskalender` | GETESTET (Etappe 4) |
| E10 | Aktionen | `/admin/hotel/promotions`, `/api/admin/hotel/promotions` | GETESTET (Etappe 4) |
| E11 | Stornobedingungen | `/admin/hotel/stornobedingungen`, `/api/admin/hotel/stornobedingungen` | GETESTET (Etappe 4) |
| E12 | Hoteleinstellungen | `/admin/hotel/einstellungen`, `/api/admin/hotel/einstellungen` | GETESTET (Etappe 4) |
| E13 | Detaildialoge | `components/hotel-admin/DetailModal.tsx`, `ui.tsx` | GETESTET (Etappe 4) |

Testanforderungen E2–E12: Zugriff nur admin, Validierung je Feld, 409 bei Duplikat, keine Änderung echter Daten (nur Testdatenbank). Belege je Bereich: FORTSCHRITT.md, Etappe 4.

## F. Restaurant-Verwaltung

| # | Funktion | Quelle | Status |
|---|---|---|---|
| F1 | Tagesmenü je Wochentag, sichtbar/verborgen | `/admin/tagesmenue`, `/api/admin/tagesmenue` | GETESTET (Etappe 4) |
| F2 | Menüvorlagen | `/api/admin/menue-vorlagen` | GETESTET (Etappe 4) |
| F3 | Speisekarte und Gassenverkauf (Einträge, Reihenfolge, Preise) | `/admin/gassenverkauf[/gerichte]`, `/api/admin/speisekarte`, `components/menu-admin/MenuEditor.tsx` | GETESTET (Etappe 4) |
| F4 | Speisekarten-PDFs (≤ 4 MB) | `/admin/karten`, `/api/admin/karten`, `components/menu-admin/CardUpload.tsx` | GETESTET (Etappe 4) |
| F5 | Reservierungen: Liste, Status, Löschen | `/admin/reservations`, `/api/admin/reservations` | GETESTET (Etappe 4) |
| F6 | Öffentliche Reservierung | `/api/reservations` | GETESTET (Etappe 3, ReservationTest) |

## G. Vertriebskanal

| # | Funktion | Quelle | Status |
|---|---|---|---|
| G1 | Kanalzuordnung (nur bestätigte übertragen) | `/admin/hotel/kanaele`, `/api/admin/hotel/kanaele` | GETESTET (Etappe 4/7, Mock) |
| G2 | Ausgehende Verfügbarkeit | `lib/hotel/channel/sync.ts`, `jobs.ts` | GETESTET (Mock; echter Kanal BLOCKIERT) |
| G3 | Eingehende Buchungen | `lib/hotel/channel/import.ts`, `/api/channel/webhook`, `signature.ts` | GETESTET (Mock) |
| G4 | Geplanter Lauf (täglich 04:00) | `/api/cron/channel`, `vercel.json` | GETESTET (Scheduler `channel:run` + Cron-Endpunkt) |
| G5 | Mock-Anbieter | `lib/hotel/channel/provider.ts` | GETESTET |

## H. E-Mail

| # | Funktion | Quelle | Status |
|---|---|---|---|
| H1 | Buchungsbestätigung an den Gast | `sendHotelBookingConfirmation`, `templates/hotel-booking.ts` | GETESTET |
| H2 | Reservierungsbestätigung an den Gast | `sendRestaurantReservationMail` | GETESTET |
| H3 | Betriebsmeldung neue Reservierung | `sendRestaurantOperatorNotice` | GETESTET |
| H4 | Versandprotokoll ohne Mailtext (SENT/FAILED/SKIPPED) | `email_logs` | GETESTET |
| H5 | Ohne SMTP: nichts versenden, nur protokollieren | `lib/mail/transport.ts` | GETESTET (STARTTLS-Pflicht wie A, Etappe 9) |
| H6 | Gemeinsames Layout und Branding | `lib/mail/layout.ts`, `branding.ts` | GETESTET (byte-gleich, MailParityTest) |

## I. Nicht übernommen bzw. ersetzt

| Quelle | Grund |
|---|---|
| Prisma, `prisma/db.ts`, `migrations/` | Ersetzt durch Eloquent und Laravel-Migrationen |
| `scripts/testdb-*.mjs` | Ersetzt durch `scripts/testdb-up.ps1`, `DatabaseGuard`, PHPUnit |
| `scripts/seed-hotel.mjs` | Übertragen als `HotelSeeder` (nur **Testdatenbank**) |
| `vercel.json`, Vercel-Cron | Ersetzt durch Cronjob `schedule:run` |
| `hotel.hotelUser` | In der Quelle unbenutzt. Tabelle bleibt für die verlustfreie Übernahme, ohne Funktion. |

## J. Sicherheit (Etappe 9, ohne Gegenstück in A)

| # | Funktion | Laravel | Status |
|---|---|---|---|
| J1 | Sicherheitsheader, HSTS nur HTTPS in Produktion | `App\Http\Middleware\SecurityHeaders` | GETESTET |
| J2 | Routenschutz aller Endpunkte, feste Liste öffentlicher Routen | `tests/Feature/Security/RouteProtectionTest.php` | GETESTET |
| J3 | Sitzungscookie in Produktion immer Secure | `config/session.php` | GETESTET |
| J4 | Keine Dateiauslieferung `storage/{path}` | `config/filesystems.php` | GETESTET |

## K. Datenübernahme (Etappe 10, nur vorbereitet)

| # | Funktion | Laravel | Status |
|---|---|---|---|
| K1 | Export aus PostgreSQL, nur lesend | `scripts/datenuebernahme/export-postgres.mjs` | GETESTET (PostgreSQL 17 mit A's Schema, `tests/Migration/run-e2e.ps1`) |
| K2 | Import mit Trockenlauf, Rollback, Abgleich | `App\Services\Migration\DataImport`, `datenuebernahme:import` | GETESTET (`DataImportTest`) |
| K3 | Zeilengenauer Abgleich | `datenuebernahme:abgleich` | GETESTET |
| K4 | Übernahme echter Daten | – | nicht ausgeführt, Freigabe nötig |

## M. Hosting (Etappe 11, nur vorbereitet)

| # | Funktion | Laravel | Status |
|---|---|---|---|
| M1 | Vertrauenswürdige Proxys | `config/trustedproxy.php`, `TRUSTED_PROXIES` | GETESTET |
| M2 | Betriebsprüfung | `php artisan betrieb:pruefen`, `App\Support\OperationsCheck` | GETESTET |
| M3 | Deployment-Paket aus einem Commit | `scripts/build-release.ps1` | GETESTET |
| M4 | Sicherung/Wiederherstellung | `docs/HOSTING.md`, `tests/Migration/backup-restore.ps1` | GETESTET |
| M5 | Deployment, DNS, Go-live | – | nicht ausgeführt, Freigabe nötig |
