# Feature-Inventar Alter Telegraf

Quelle: innerer Klon A @ `acb5aae`. Ermittelt aus 33 Seiten, 31 Route-Handlern, `lib/` und `prisma/contract.prisma`.
Status nach [FORTSCHRITT.md](FORTSCHRITT.md): OFFEN · IN ARBEIT · IMPLEMENTIERT · GETESTET · ABGENOMMEN.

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
| A8 | SEO-Grundlage | Titelvorlage, Beschreibung, Canonical, Open Graph, robots | `app/layout.tsx`, `lib/site.ts` | `layouts/base.blade.php`, `config/site.php` | `APP_URL` | Metadaten je Seite | IN ARBEIT |
| A9 | Sitemap, robots.txt | Domain aus `NEXT_PUBLIC_SITE_URL` | `app/sitemap.ts`, `app/robots.ts` | Controller, Domain aus `APP_URL` | – | Inhalt, Domain | OFFEN |
| A10 | Fehlerseiten | 404, Fehlerseite | `app/not-found.tsx`, `app/error.tsx` | `resources/views/errors/*` | – | Statuscodes, kein Stacktrace in Produktion | OFFEN |
| A11 | Geldbeträge | exakte Dezimalrechnung | `lib/money.ts` | `App\Support\Money` (BCMath) | bcmath | Rundung wie in der Quelle, Summen | GETESTET (Etappe 2) |
| A12 | Zeit/Zeitzone | Europe/Vienna für Fachlogik, Kalendertage | `lib/hotel/time.ts`, Temporal | Carbon, `config('site.timezone')` | – | Sommer- und Winterzeit, Fristen um Mitternacht | GETESTET (Etappe 2) |

## B. Öffentliche Website

| # | Funktion | Quelle | Laravel | Testanforderungen | Status |
|---|---|---|---|---|---|
| B1 | Startseite | `app/page.tsx` | Blade | Laden, Mobil/Desktop, Metadaten | OFFEN (Platzhalter) |
| B2 | Hotelseite mit Zimmerpräsentation | `app/hotel/page.tsx`, `components/hotel/RoomPresentation.tsx` | Blade + Alpine | Zimmer aus DB, Bilder, Ausstattung | OFFEN |
| B3 | Zimmerbild-Auslieferung | `app/hotel/zimmerbild/[id]/route.ts` | Controller, Binärantwort | Content-Type, Cache, 404 | OFFEN |
| B4 | Restaurantseite inkl. Tagesmenü, Reservierungswidget | `app/restaurant/page.tsx`, `components/ReservationWidget.tsx` | Blade + Alpine | Tagesmenü, Formular | OFFEN |
| B5 | Speisekarte | `app/restaurant/speisekarte/page.tsx`, `components/PublicMenu.tsx` | Blade | Einträge, Reihenfolge | OFFEN |
| B6 | Gassenverkauf | `app/restaurant/gassenverkauf/page.tsx`, `components/DeliveryLinks.tsx` | Blade | Einträge, Lieferlinks | OFFEN |
| B7 | Speisekarten-PDF | `app/karten/[slug]/route.ts`, `lib/menu/cards.ts` | Controller | PDF, 404, Größe | OFFEN |
| B8 | Frühstücksseite mit Galerie | `app/fruehstueck/page.tsx`, `lib/fruehstueck.ts` | Blade | Bilder | OFFEN |
| B9 | Kontakt mit Karte | `app/kontakt/page.tsx`, `components/GoogleMap.tsx` | Blade; Karte erst nach Zustimmung, wie in der Quelle | Ohne Zustimmung kein Google-Aufruf | OFFEN |
| B10 | Impressum, Datenschutz, AGB | `app/impressum`, `app/datenschutz`, `app/agb` | Blade, **Inhalt wörtlich** | Textgleichheit mit der Quelle | OFFEN |
| B11 | Stornobedingungen | `app/stornobedingungen/page.tsx` | Blade, Staffel aus der DB | Gleiche Aussagen wie in der Quelle | OFFEN |
| B12 | Navigation, Footer | `components/Navbar.tsx`, `SiteFooter.tsx`, `LegalShell.tsx` | Blade-Partials | Links, mobiles Menü | OFFEN |

## C. Hotel – Buchung

| # | Funktion | Quelle | Laravel | Abh. | Testanforderungen | Status |
|---|---|---|---|---|---|---|
| C1 | Verfügbarkeitssuche | `lib/hotel/availability.ts`, `inventory.ts`, `/api/hotel/verfuegbarkeit` | `AvailabilityService` | Zimmer, Sperren, Buchungen, Inventar | Sperren, Belegung, Bettart, max_occupancy | GETESTET (Etappe 2) |
| C2 | Zimmerzuteilung | `lib/hotel/allocation.ts` | `RoomAllocator` | Zimmer | Bettart passt, keine Überbelegung | GETESTET (Etappe 2) |
| C3 | Preisberechnung | `lib/hotel/pricing.ts`, `rate-calendar.ts` | `PricingService` | Raten, Tagespreise, Grundpreis | Grund- vs. Tagespreis, Belegung, Rundung | GETESTET (Etappe 2) |
| C4 | Kurtaxe | `lib/hotel/city-tax.ts` | `CityTaxCalculator` | – | Unverändert gegenüber der Quelle | GETESTET (Etappe 2) |
| C5 | Aktionen und Aktionscode | `lib/hotel/promotions.ts` | `PromotionService` | Promotions | Fenster, Code, Prozent/Betrag, Kombination | GETESTET (Etappe 2) |
| C6 | Buchungsstrecke | `app/hotel/buchen/page.tsx`, `/api/hotel/buchung`, `lib/hotel/booking-service.ts` | `BookingController`, `CreateBookingAction` | C1–C5, Gast | Erfolg, ungültige Daten, nicht verfügbar | GETESTET (JSON-Endpunkt, Etappe 2) · Blade-Seite OFFEN (Etappe 3) |
| C7 | Doppelbuchungsschutz | Sperre der Hotelzeile in der Transaktion | `lockForUpdate`, READ COMMITTED | InnoDB | **Zwei echte gleichzeitige Verbindungen**, Rollback | GETESTET (Etappe 2) |
| C8 | Buchungsnummer | `lib/hotel/booking-number.ts` | `BookingNumberGenerator` | Unique | Format, Eindeutigkeit | GETESTET (Etappe 2) |
| C9 | Gastdaten-Prüfung, Länderliste | `lib/hotel/guest-validation.ts`, `countries.ts` | Form Request + Regeln | – | Feldfehler wie in der Quelle | GETESTET (Etappe 2) |
| C10 | Zustimmungsnachweis AGB/Storno | `lib/hotel/consent.ts` | `ConsentService` | – | Text und Version wie in der Quelle | GETESTET (Etappe 2) |
| C11 | Stornierung und Gebühr | `lib/hotel/cancellation.ts` | `CancellationService` | Richtlinie, Schnappschuss | Fristen, Basis, Schnappschuss maßgeblich | GETESTET (Etappe 2) |
| C12 | No-Show | Richtlinie `no_show_fee_percent` | ebenda | – | 100 %-Regel laut Daten | GETESTET (Etappe 2) |
| C13 | Erfassung durch den Betrieb | `lib/hotel/operator-booking.ts` | `OperatorBookingAction` | C7 | Gleiche Sperre wie C7 | OFFEN (Etappe 6, gleiche Sperre) |

## D. Zahlung (Kartengarantie)

| # | Funktion | Quelle | Laravel | Testanforderungen | Status |
|---|---|---|---|---|---|
| D1 | Garantie je Rate (`card_guarantee_required`) | `lib/hotel/payment/guarantee.ts` | `GuaranteeService` | Aus, wenn Schlüssel fehlen | IN ARBEIT (Anforderung je Rate GETESTET, Anbieter Etappe 5) |
| D2 | SetupIntent, nur Hinterlegung, **keine Zahlung** | `lib/hotel/payment/stripe.ts`, `/api/hotel/zahlung/setup` | Stripe-PHP-SDK | Erfolg, Fehlschlag, 3-D Secure (Testmodus) | OFFEN |
| D3 | Kartenprüfung vor Buchung, Wiederverwendung verhindern | `verifyCardSetup`, `assertCardNotReused` | ebenda | Fehlgeschlagene Prüfung → keine Buchung | OFFEN |
| D4 | Spätere Belastung (Storno/No-Show) nur nach Regel | `chargeDecision`, `evaluateChargeBasis` | ebenda | Nur bei zulässiger Grundlage | OFFEN |
| D5 | Webhook mit Signatur und Idempotenz | `/api/zahlung/webhook`, `stripe-webhook.ts` | `StripeWebhookController` | Ungültige Signatur, doppeltes Ereignis, 6 Ereignistypen | OFFEN |
| D6 | Schutz vor Live-Schlüssel ohne `STRIPE_ALLOW_LIVE` | `lib/hotel/payment/index.ts` | `config/services.php` + Prüfung | `sk_live_` abgewiesen | OFFEN |
| D7 | Kartenmarke und letzte 4 Ziffern speichern | `card_metadata` | `bookings.card_brand/last4` | Kein Ablaufdatum gespeichert | OFFEN (Schema GETESTET) |

## E. Hotel-Verwaltung

| # | Funktion | Quelle (Seite / API) | Status |
|---|---|---|---|
| E1 | Übersicht | `/admin/hotel` | OFFEN (Zugriffsschutz GETESTET) |
| E2 | Buchungen: Liste, Detail, Anlage, Status, Storno, Gebührenvorschau | `/admin/hotel/buchungen`, `/api/admin/hotel/buchungen` | OFFEN |
| E3 | Belegungskalender, Zimmersperren | `/admin/hotel/kalender`, `/api/admin/hotel/kalender` | OFFEN |
| E4 | Gäste | `/admin/hotel/gaeste`, `/api/admin/hotel/gaeste` | OFFEN |
| E5 | Zimmer (Bettart/Belegung nur Anzeige) | `/admin/hotel/zimmer`, `/api/admin/hotel/zimmer` | OFFEN |
| E6 | Zimmerarten und Bilder (Upload ≤ 6 MB) | `/admin/hotel/zimmerarten[/bilder]`, `/api/admin/hotel/zimmerarten`, `/zimmerbilder` | OFFEN |
| E7 | Ausstattung und Zuordnung | `/admin/hotel/ausstattung`, `/api/admin/hotel/ausstattung[/zuordnung]` | OFFEN |
| E8 | Grundpreise | `/admin/hotel/preise`, `/api/admin/hotel/preise` | OFFEN |
| E9 | Preiskalender (Tagespreise) | `/admin/hotel/preiskalender`, `/api/admin/hotel/preiskalender` | OFFEN |
| E10 | Aktionen | `/admin/hotel/promotions`, `/api/admin/hotel/promotions` | OFFEN |
| E11 | Stornobedingungen | `/admin/hotel/stornobedingungen`, `/api/admin/hotel/stornobedingungen` | OFFEN |
| E12 | Hoteleinstellungen | `/admin/hotel/einstellungen`, `/api/admin/hotel/einstellungen` | OFFEN |
| E13 | Detaildialoge | `components/hotel-admin/DetailModal.tsx`, `ui.tsx` | OFFEN |

Testanforderungen E2–E12: Zugriff nur admin, Validierung je Feld, 409 bei Duplikat, keine Änderung echter Daten (nur Testdatenbank).

## F. Restaurant-Verwaltung

| # | Funktion | Quelle | Status |
|---|---|---|---|
| F1 | Tagesmenü je Wochentag, sichtbar/verborgen | `/admin/tagesmenue`, `/api/admin/tagesmenue` | OFFEN |
| F2 | Menüvorlagen | `/api/admin/menue-vorlagen` | OFFEN |
| F3 | Speisekarte und Gassenverkauf (Einträge, Reihenfolge, Preise) | `/admin/gassenverkauf[/gerichte]`, `/api/admin/speisekarte`, `components/menu-admin/MenuEditor.tsx` | OFFEN |
| F4 | Speisekarten-PDFs (≤ 4 MB) | `/admin/karten`, `/api/admin/karten`, `components/menu-admin/CardUpload.tsx` | OFFEN |
| F5 | Reservierungen: Liste, Status, Löschen | `/admin/reservations`, `/api/admin/reservations` | OFFEN |
| F6 | Öffentliche Reservierung | `/api/reservations` | OFFEN |

## G. Vertriebskanal

| # | Funktion | Quelle | Status |
|---|---|---|---|
| G1 | Kanalzuordnung (nur bestätigte übertragen) | `/admin/hotel/kanaele`, `/api/admin/hotel/kanaele` | OFFEN |
| G2 | Ausgehende Verfügbarkeit | `lib/hotel/channel/sync.ts`, `jobs.ts` | OFFEN |
| G3 | Eingehende Buchungen | `lib/hotel/channel/import.ts`, `/api/channel/webhook`, `signature.ts` | OFFEN |
| G4 | Geplanter Lauf (täglich 04:00) | `/api/cron/channel`, `vercel.json` | OFFEN → Laravel-Scheduler + Cronjob |
| G5 | Mock-Anbieter | `lib/hotel/channel/provider.ts` | OFFEN |

## H. E-Mail

| # | Funktion | Quelle | Status |
|---|---|---|---|
| H1 | Buchungsbestätigung an den Gast | `sendHotelBookingConfirmation`, `templates/hotel-booking.ts` | OFFEN |
| H2 | Reservierungsbestätigung an den Gast | `sendRestaurantReservationMail` | OFFEN |
| H3 | Betriebsmeldung neue Reservierung | `sendRestaurantOperatorNotice` | OFFEN |
| H4 | Versandprotokoll ohne Mailtext (SENT/FAILED/SKIPPED) | `email_logs` | OFFEN (Schema GETESTET) |
| H5 | Ohne SMTP: nichts versenden, nur protokollieren | `lib/mail/transport.ts` | OFFEN |
| H6 | Gemeinsames Layout und Branding | `lib/mail/layout.ts`, `branding.ts` | OFFEN |

## I. Nicht übernommen bzw. ersetzt

| Quelle | Grund |
|---|---|
| Prisma, `prisma/db.ts`, `migrations/` | Ersetzt durch Eloquent und Laravel-Migrationen |
| `scripts/testdb-*.mjs` | Ersetzt durch `scripts/testdb-up.ps1`, `DatabaseGuard`, PHPUnit |
| `scripts/seed-hotel.mjs` | Wird in Etappe 2 als Seeder für die **Testdatenbank** übertragen |
| `vercel.json`, Vercel-Cron | Ersetzt durch Cronjob `schedule:run` |
| `hotel.hotelUser` | In der Quelle unbenutzt. Tabelle bleibt für die verlustfreie Übernahme, ohne Funktion. |
