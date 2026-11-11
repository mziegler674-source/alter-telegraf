# Produktionsumgebung: Variablen und Pflichtschritte

Stand: 28. Oktober 2026

Diese Datei nennt jede Variable, die der Betrieb in der Produktionsumgebung
setzen muss, und was passiert, wenn sie fehlt. **Es stehen hier keine
Werte** – nur Namen, Zweck und Wirkung. Die Werte gehören in die
Umgebungsverwaltung des Hosters, nicht ins Repository; `.gitignore` schließt
`.env*` bis auf `.env.example` aus.

Die Vorlage mit allen Namen ist [`.env.example`](../.env.example).

---

## 1. Ohne diese Werte startet die Anwendung nicht

| Variable | Zweck | Fehlt sie, dann |
|---|---|---|
| `DATABASE_URL` | Verbindung zur Datenbank | Die Anwendung startet nicht. |
| `AUTH_SECRET` | Unterschreibt das Sitzungstoken (`lib/auth.ts`) | `lib/auth.ts` wirft beim Laden einen Fehler. Dieselbe Variable dient auch dem Missbrauchsschutz als Geheimnis für die Streuwerte. |

`AUTH_SECRET` muss in der Produktionsumgebung ein anderer Wert sein als in
der Entwicklung. Ein Wechsel macht alle bestehenden Anmeldungen ungültig –
gewollt, wenn ein Token in falsche Hände geraten ist.

---

## 2. Ohne diese Werte fehlt eine Funktion – ohne Absturz

| Variable | Fehlt sie, dann |
|---|---|
| `NEXT_PUBLIC_SITE_URL` | Canonical-Verweise, `sitemap.xml`, `robots.txt` und Open-Graph-Angaben zeigen auf die Hostingdomain (`VERCEL_PROJECT_PRODUCTION_URL`) und lokal auf `http://localhost:3000`. Suchmaschinen führen dann die falsche Adresse. **Vor der Freigabe zu setzen**, Form: `https://www.altertelegraf.at` ohne Schrägstrich am Ende. Ausgewertet in `lib/site.ts` (`websiteUrl()`). **Muss beim Bauen gesetzt sein – siehe den Hinweis direkt unter dieser Tabelle.** |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASSWORD`, `SMTP_FROM` | **Es wird keine einzige E-Mail verschickt.** Buchungen und Reservierungen werden normal gespeichert, der Versand wird in `public."emailLog"` als `SKIPPED` protokolliert. Gäste erhalten keine Bestätigung. Alle fünf Werte sind nötig – vier genügen nicht. |
| `RESERVATION_NOTIFICATION_EMAIL` | Der Betrieb erhält keine Meldung über neue Tischreservierungen. Die Gastbestätigung läuft weiter. |
| `STRIPE_SECRET_KEY`, `STRIPE_PUBLISHABLE_KEY`, `STRIPE_WEBHOOK_SECRET` | Die Kartengarantie ist abgeschaltet; die Buchungsstrecke läuft mit Zahlung vor Ort. Siehe Abschnitt 4. |
| `CHANNEL_PROVIDER`, `CHANNEL_PROPERTY_ID`, `CHANNEL_API_TOKEN`, `CHANNEL_WEBHOOK_SECRET` | Die Anbindung an den Vertriebskanal ist abgeschaltet. Buchungen, Kalender und Verfügbarkeit laufen weiter, es wird nur nichts nach außen gemeldet. Einträge in `hotel."syncJob"` bleiben auf `PENDING` – das ist der heutige Normalzustand und kein Fehler. |
| `CRON_SECRET` | `/api/cron/channel` ist abgeschaltet. Solange kein Vertriebskanal angebunden ist, ohne Wirkung. |

### `NEXT_PUBLIC_SITE_URL` wirkt erst nach einem neuen Deployment

Diese Variable nachträglich einzutragen genügt **nicht**. Sie muss schon
beim Bauen gesetzt sein, denn `sitemap.xml`, `robots.txt` und die
Canonical-Verweise der statischen Seiten werden während `next build`
erzeugt und frieren den damaligen Wert ein.

Am 29.10.2026 gemessen:

| Lauf | Ergebnis in `/robots.txt` |
|---|---|
| Variable nur zur Laufzeit gesetzt (`next start`) | `Host: http://localhost:3000` – **keine Wirkung** |
| Variable beim Bauen gesetzt (`next build`) | `Host: https://www.altertelegraf.at` – richtig |

Nachweis im Build: `.next/server/app/robots.txt.body` und
`.next/server/app/sitemap.xml.body` sind vorberechnete Dateien, und
`.next/server/app/datenschutz.html` enthält den Canonical-Verweis als
festen Text.

**Daraus folgt für Vercel:** Die Variable in den Projekteinstellungen
eintragen **und danach neu deployen**. Ohne das zweite Deployment nennen
Sitemap und Canonical weiter die Hostingdomain. Dasselbe gilt für jede
spätere Änderung der Domain.

---

## 3. Nur für Entwicklung und Tests

| Variable | Zweck |
|---|---|
| `DATABASE_URL_TEST` | Die lokale, isolierte Testdatenbank. `scripts/testdb-guard.mjs` verlangt: Host `localhost`, Name enthält `test`, und ein anderer Host als die Produktionsdatenbank. **In der Produktionsumgebung nicht setzen.** |
| `MAIL_TRANSPORT=mock` | Verschickt nichts, merkt sich Nachrichten im Speicher. **In der Produktionsumgebung nicht setzen.** |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Nur für `scripts/create-admin.mjs`, und nur beim Aufruf. Diese Werte gehören in keine dauerhafte Umgebungsdatei. |

---

## 4. Stripe: vom Testmodus in den Echtbetrieb

Die Anwendung weist einen `sk_live_`-Schlüssel ab, solange
`STRIPE_ALLOW_LIVE` nicht auf `true` steht (`lib/hotel/payment/index.ts`).
Diese Reihenfolge ist einzuhalten:

1. Stripe-Konto verifizieren, bis `charges_enabled: true` gemeldet wird
   (Stand 28.10.2026: `false`).
2. Live-Schlüssel ausschließlich in der Produktionsumgebung setzen –
   getrennt von den Vorschau-Umgebungen, die weiter Testschlüssel führen.
3. Eigenen **Live**-Webhook auf `https://<domain>/api/zahlung/webhook`
   anlegen und dessen `whsec_…` als `STRIPE_WEBHOOK_SECRET` eintragen. Das
   Geheimnis aus `stripe listen` gilt nur lokal und ist hier unbrauchbar.
   Benötigte Ereignisse: siehe `docs/payment-kartengarantie.md`.
4. `STRIPE_ALLOW_LIVE=true` setzen.
5. Zahlungsarten im Live-Modus auf Karte beschränken.
6. Erst dann `cardGuaranteeRequired` an einem Tarif aktivieren – im Admin
   unter *Hotel → Preise/Tarife*. Das ist der eigentliche Schalter; ohne ihn
   verlangt die Buchungsstrecke keine Karte.
7. Abnahmetest mit einer eigenen Karte, nach ausdrücklicher Freigabe.

Was dabei rechtlich noch zu klären ist, steht in
[`freigaben.md`](freigaben.md) Punkt 3.

---

## 5. Was in der Produktionsumgebung nicht gesetzt sein darf

| Variable | Grund |
|---|---|
| `MAIL_TRANSPORT=mock` | Gäste erhielten keine Bestätigung, ohne dass es auffällt. |
| `DATABASE_URL_TEST` | Hat dort keinen Zweck und erhöht nur die Verwechslungsgefahr. |
| `ADMIN_PASSWORD` | Ein Zugangswort gehört nicht in eine dauerhafte Umgebung. |
| `STRIPE_ALLOW_LIVE` | Erst setzen, wenn Abschnitt 4 vollständig abgearbeitet ist. |

---

## 6. Prüfung nach dem Setzen

Ohne Secrets und ohne Schreibzugriff:

```
npx tsc --noEmit
npx eslint .
npx next build
npx prisma db verify
```

Nach dem Deployment im Browser zu prüfen: `/sitemap.xml` und `/robots.txt`
müssen die echte Domain nennen, nicht `localhost` und nicht die
Hostingdomain. Genau daran erkennt man ein fehlendes
`NEXT_PUBLIC_SITE_URL`.
