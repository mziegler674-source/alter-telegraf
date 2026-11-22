# URL- und API-Zuordnung (Routing-Konzept)

Quelle: Next.js App Router in A @ `acb5aae`, mit 33 Seiten und 31 Route-Handlern.
Grundsatz: **Alle öffentlichen URLs bleiben unverändert.** Eine Weiterleitung wird nur gesetzt, wenn sich eine URL zwingend ändert. Das ist derzeit bei keiner URL der Fall.

## Architektur

| Schicht | Datei | Middleware | Zweck |
|---|---|---|---|
| Öffentliche Seiten | `routes/public.php` | `public` (**ohne Sitzung, ohne Cookie**) | Blade-Seiten, Dateien (PDF, Zimmerbilder), robots/sitemap |
| Verwaltung (Seiten) | `routes/web.php`, Präfix `/admin` | `web` + `role:admin,employee` bzw. `role:admin` | Blade-Seiten mit Formularen |
| Verwaltung (Daten) | `routes/web.php`, Präfix `/api/admin` | `web` + `role:…` | JSON für Alpine-Komponenten, Sitzung und CSRF-Header `X-CSRF-TOKEN` |
| Öffentliche Formulare | `routes/web.php`, Präfix `/api/...` | `web` + Throttle | Buchung, Verfügbarkeit, Reservierung, Kartenvorbereitung, mit CSRF |
| Eingehende Webhooks | `routes/api.php` | `api` (zustandslos, **ohne** CSRF) | Stripe, Vertriebskanal. Absicherung über Signaturprüfung. |
| Geplanter Lauf | `routes/console.php` (Scheduler) + optional HTTP mit `CRON_SECRET` | – | Kanal-Synchronisierung |

Die Admin- und Formular-Endpunkte bleiben unter `/api/...`, liegen in Laravel aber in der Gruppe `web`. Dadurch gelten Sitzung, CSRF und Rollenprüfung serverseitig, genau wie in der Quelle mit `requireAdmin()`.

## Öffentliche Seiten

Alle Seiten in `routes/public.php` (Gruppe `public`: keine Sitzung, kein Cookie, kein CSRF-Token im HTML). Prüfung: `PageParityTest` (statisch gegen A) und Browsertests in `tests/Browser/`.

| URL (unverändert) | Quelle | Laravel | Status |
|---|---|---|---|
| `/` | app/page.tsx | `Route::view` → `public.home` | **GETESTET** |
| `/hotel` | app/hotel/page.tsx | `Web\HotelPageController` | **GETESTET** |
| `/hotel/buchen` | app/hotel/buchen/page.tsx + layout.tsx | `Route::view` → `public.hotel.buchen`, Logik `resources/js/booking.js` | **GETESTET** (statisch + Browser 72 Prüfungen) |
| `/hotel/zimmerbild/{id}` | app/hotel/zimmerbild/[id]/route.ts | `Web\FileController@roomImage` | **GETESTET** |
| `/restaurant` | app/restaurant/page.tsx | `Web\RestaurantPageController` | **GETESTET** |
| `/restaurant/speisekarte` | app/restaurant/speisekarte/page.tsx | `Route::view` + `<x-public-menu>` | **GETESTET** |
| `/restaurant/gassenverkauf` | app/restaurant/gassenverkauf/page.tsx | Closure-Route + `<x-public-menu>` | **GETESTET** |
| `/karten/{slug}` | app/karten/[slug]/route.ts | `Web\FileController@menuCard` | **GETESTET** |
| `/fruehstueck` | app/fruehstueck/page.tsx | `Route::view` | **GETESTET** |
| `/kontakt`, `/impressum`, `/datenschutz` | app/…/page.tsx | `Route::view`, Texte wörtlich | **GETESTET** |
| `/agb`, `/stornobedingungen` | app/…/page.tsx | `Web\LegalPageController` (Werte aus der DB) | **GETESTET** |
| `/sitemap.xml`, `/robots.txt` | app/sitemap.ts, app/robots.ts | `Web\SeoController` | **GETESTET** |
| 404 / 500 | app/not-found.tsx, app/error.tsx | `errors/404`, `errors/500` | 404 **GETESTET**, 500 IMPLEMENTIERT |
| `/login` | app/login/page.tsx | `LoginController` (Gruppe `web`) | **GETESTET** |

## Öffentliche Formular-Endpunkte (Gruppe `web`: Sitzung + CSRF `X-CSRF-TOKEN`)

| Endpunkt | Quelle | Laravel | Status |
|---|---|---|---|
| POST `/api/hotel/verfuegbarkeit` | app/api/hotel/verfuegbarkeit/route.ts | `Hotel\AvailabilityController` | **GETESTET** |
| POST `/api/hotel/buchung` | app/api/hotel/buchung/route.ts | `Hotel\BookingController` | **GETESTET** |
| POST `/api/hotel/zahlung/setup` | app/api/hotel/zahlung/setup/route.ts | `Hotel\CardSetupController` – bis Etappe 5 immer 503 „Die Kartenhinterlegung ist derzeit nicht verfügbar.“ (wie A ohne Anbieter) | GETESTET (Stand Etappe 3) |
| POST `/api/reservations` | app/api/reservations/route.ts | `Restaurant\ReservationController` | **GETESTET** |
| GET `/api/csrf-token` | – (neu, D7) | Closure: `{token}`, `Cache-Control: no-store`; startet die Sitzung | **GETESTET** |

## Authentifizierung

| Quelle | Laravel | Status |
|---|---|---|
| POST `/api/auth/login` (JSON, JWT-Cookie `session`) | POST `/login` (Formular, Laravel-Sitzung, CSRF) | **GETESTET** |
| POST `/api/auth/logout` | POST `/logout` | **GETESTET** |

Die JSON-Endpunkte hatten nur die eigene Anmeldeseite als Aufrufer. Eine Weiterleitung ist nicht nötig.

## Verwaltung – Seiten

| URL (unverändert) | Rolle | Etappe | Status |
|---|---|---|---|
| `/admin` | admin, employee | 1 / 4 | Zugriffsschutz **GETESTET**, Inhalt OFFEN |
| `/admin/tagesmenue` | admin, employee | 4 | OFFEN |
| `/admin/karten` | admin, employee | 4 | OFFEN |
| `/admin/reservations` | admin, employee | 4 | OFFEN |
| `/admin/gassenverkauf`, `/admin/gassenverkauf/gerichte` | admin, employee | 4 | OFFEN |
| `/admin/hotel` | **admin** | 1 / 6 | Zugriffsschutz **GETESTET**, Inhalt OFFEN |
| `/admin/hotel/buchungen` | admin | 6 | OFFEN |
| `/admin/hotel/kalender` | admin | 6 | OFFEN |
| `/admin/hotel/gaeste` | admin | 6 | OFFEN |
| `/admin/hotel/zimmer` | admin | 6 | OFFEN |
| `/admin/hotel/zimmerarten`, `/admin/hotel/zimmerarten/bilder` | admin | 6 | OFFEN |
| `/admin/hotel/ausstattung` | admin | 6 | OFFEN |
| `/admin/hotel/preise`, `/admin/hotel/preiskalender` | admin | 6 | OFFEN |
| `/admin/hotel/promotions` | admin | 6 | OFFEN |
| `/admin/hotel/stornobedingungen` | admin | 6 | OFFEN |
| `/admin/hotel/einstellungen` | admin | 6 | OFFEN |
| `/admin/hotel/kanaele` | admin | 7 | OFFEN |

> Die Rollen der Restaurant-Admin-API, also ob `employee` oder nur `admin` zugreifen darf, werden je Endpunkt beim Übertragen aus `requireAdmin(...)` der Quelle übernommen und nicht geraten.

## Verwaltung – Daten (`/api/admin/...`)

| Endpunkt (unverändert) | Methoden | Etappe |
|---|---|---|
| `/api/admin/tagesmenue` | POST | 4 |
| `/api/admin/menue-vorlagen` | GET DELETE | 4 |
| `/api/admin/speisekarte` | GET POST PATCH DELETE | 4 |
| `/api/admin/karten` | GET POST DELETE (PDF-Upload) | 4 |
| `/api/admin/reservations` | GET PATCH DELETE | 4 |
| `/api/admin/hotel/buchungen` | GET POST PATCH | 6 |
| `/api/admin/hotel/kalender` | GET POST PATCH DELETE | 6 |
| `/api/admin/hotel/gaeste` | GET POST PATCH | 6 |
| `/api/admin/hotel/zimmer` | GET POST PATCH DELETE | 6 |
| `/api/admin/hotel/zimmerarten` | GET POST PATCH DELETE | 6 |
| `/api/admin/hotel/zimmerbilder` | GET POST PATCH DELETE (Bild-Upload) | 6 |
| `/api/admin/hotel/ausstattung` | GET POST PATCH DELETE | 6 |
| `/api/admin/hotel/ausstattung/zuordnung` | PUT | 6 |
| `/api/admin/hotel/preise` | GET PUT | 6 |
| `/api/admin/hotel/preiskalender` | GET POST | 6 |
| `/api/admin/hotel/promotions` | GET POST PATCH DELETE | 6 |
| `/api/admin/hotel/stornobedingungen` | GET POST PATCH DELETE | 6 |
| `/api/admin/hotel/einstellungen` | GET PUT | 6 |
| `/api/admin/hotel/kanaele` | GET POST | 7 |

Fehlerformat wie in der Quelle (`lib/admin-api.ts handle()`): `{ "error": "…", "details"?: … }`, Status 400/401/403/409/429/500. Eine Unique-Verletzung liefert 409 mit „Ein Eintrag mit diesem Wert existiert bereits.“ In MySQL ist das SQLSTATE `23000` / Fehler 1062, nicht `23505`.

## Öffentliche Endpunkte

| Endpunkt (unverändert) | Methode | Schutz | Etappe |
|---|---|---|---|
| `/api/hotel/verfuegbarkeit` | POST | CSRF | 2 – **GETESTET** |
| `/api/hotel/buchung` | POST | CSRF, 8/Aufrufer + 5/E-Mail je 15 min, Transaktion mit Zeilensperre | 2 – **GETESTET** |
| `/api/hotel/zahlung/setup` | POST | CSRF; nur SetupIntent, **keine Zahlung**; bis Etappe 5: 503 | 3 (Gerüst) / 5 |
| `/api/reservations` | POST | CSRF, 8/Aufrufer + 4/E-Mail je 10 min | 3 – **GETESTET** |

## Eingehende Aufrufe (ohne CSRF, mit Signatur)

| Endpunkt (unverändert) | Methode | Absicherung | Etappe |
|---|---|---|---|
| `/api/zahlung/webhook` | POST | Stripe-Signatur (`STRIPE_WEBHOOK_SECRET`), Idempotenz über `payment_events (provider, event_id)` | 5 |
| `/api/channel/webhook` | POST | Signatur (`CHANNEL_WEBHOOK_SECRET`), Idempotenz über `sync_jobs (provider, message_id)` | 7 |
| `/api/cron/channel` | GET | `CRON_SECRET`; auf Managed Hosting zusätzlich `php artisan schedule:run` per Cronjob | 7 |

Stripe-Ereignisse der Quelle: `setup_intent.succeeded`, `setup_intent.setup_failed`, `payment_intent.succeeded`, `payment_intent.payment_failed`, `payment_intent.requires_action`, `payment_method.detached`.

**Die Webhook-URL bleibt identisch.** In Stripe muss deshalb nichts umkonfiguriert werden. Neue Live-Webhooks werden nicht angelegt.

## Neu hinzugekommen (technisch, ohne Gegenstück)

| URL | Zweck |
|---|---|
| `/up` | Laravel-Healthcheck, nur „OK“ |
