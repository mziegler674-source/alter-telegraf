# Lokale Testdatenbank

Ohne eine isolierte Testdatenbank darf in diesem Projekt kein schreibender
Test und keine Migration laufen – die einzige konfigurierte Verbindung zeigt
auf die Produktionsdatenbank mit den echten Buchungen.

Diese Seite beschreibt, wie die Trennung hergestellt und **überprüft** wird.

## Warum PostgreSQL 17

Die Produktionsdatenbank läuft auf **PostgreSQL 17.2** (am 20.10.2026
ausgelesen). Die Testdatenbank sollte dieselbe Hauptversion haben, sonst
verhalten sich Migrationen und Prüfbedingungen möglicherweise anders. SQLite
oder eine In-Memory-Nachbildung scheiden aus: Das Schema nutzt eigene
Postgres-Namensräume (`hotel`), `bytea`, Teilindizes und `CHECK`-Bedingungen.

## Schritt 1: PostgreSQL installieren

**Das muss der Betreiber selbst ausführen** – eine Installation ist ein
Eingriff ins System und gehört nicht in einen automatisierten Lauf.

In einer PowerShell **als Administrator**:

```powershell
winget install --id PostgreSQL.PostgreSQL.17 --source winget
```

Der Installationsassistent fragt nach einem Passwort für den Benutzer
`postgres`. Dieses Passwort wird gleich gebraucht; es gehört **nicht** in
Git, sondern ausschließlich in `.env.local`.

Alternative ohne Administratorrechte: die ZIP-Variante von EnterpriseDB
(„PostgreSQL Binaries"), entpacken und mit `initdb` und `pg_ctl` starten.
Aufwändiger, aber ohne Eingriff in die Systemdienste.

**Nicht empfohlen:** Docker Desktop. Es wäre schwerer, und seine Lizenz ist
für Unternehmen ab einer bestimmten Größe kostenpflichtig – das Projekt soll
ohne laufende Kosten auskommen.

Nach der Installation prüfen:

```powershell
psql --version
Get-Service -Name "postgresql*"
```

## Schritt 2: Verbindung eintragen

In `.env.local` – niemals in `.env.example`, niemals in Git:

```
DATABASE_URL_TEST=postgres://postgres:DEIN_PASSWORT@localhost:5432/alter_telegraf_test
```

Der Datenbankname **muss** die Zeichenfolge `test` enthalten. Das ist keine
Höflichkeitsregel, sondern eine der vier Bedingungen des Riegels.

## Schritt 3: Isolation prüfen – vor allem anderen

```bash
node scripts/testdb-guard.mjs
```

Der Riegel (`scripts/testdb-guard.mjs`) gibt eine Verbindung nur frei, wenn
**alle vier** Bedingungen erfüllt sind:

1. `DATABASE_URL_TEST` ist gesetzt.
2. Der Host ist `localhost` bzw. `127.0.0.1`.
3. Der Datenbankname enthält `test`.
4. Die URL unterscheidet sich von `DATABASE_URL`, und Test und Produktion
   zeigen nicht auf denselben entfernten Host.

Eine Bedingung allein genügt nicht: Eine entfernte Datenbank kann „test"
heißen, und eine lokale kann eine Produktionskopie sein.

Ausgegeben werden nur Host, Port und Datenbankname – **nie** eine
vollständige URL und nie ein Passwort.

## Schritt 4: Datenbank anlegen

```bash
node scripts/testdb-setup.mjs            # nur prüfen
node scripts/testdb-setup.mjs --anlegen  # anlegen, falls sie fehlt
```

Das Skript läuft erst nach dem Riegel, legt die Datenbank über die
Wartungsverbindung `postgres` an und macht anschließend eine **Gegenprobe**:
Es liest `current_database()` aus der neuen Verbindung und bricht ab, wenn
dort etwas anderes steht als erwartet.

## Schritt 5: Schema einspielen

Die Prisma-Befehle lesen `DATABASE_URL`. Für den Testlauf wird sie **nur für
diesen einen Befehl** überschrieben:

```bash
DATABASE_URL="$DATABASE_URL_TEST" npx prisma db migrate
DATABASE_URL="$DATABASE_URL_TEST" npx prisma db verify
```

Unter PowerShell:

```powershell
$env:DATABASE_URL = $env:DATABASE_URL_TEST
npx prisma db migrate
```

> **Achtung:** Diese Zeile ist die gefährlichste im ganzen Projekt. Wer sie
> ohne gesetztes `DATABASE_URL_TEST` ausführt, migriert die Produktion.
> Deshalb **immer zuerst Schritt 3**, und die Setzung nur in der Sitzung,
> nicht dauerhaft im Profil.

## Schritt 6: Testdaten

Ausschließlich künstliche Daten. Keine Kopie echter Gäste oder Buchungen –
weder zum Testen noch „nur kurz". Testgäste tragen Adressen auf `.invalid`,
damit sie nie versehentlich angeschrieben werden und sich jederzeit
eindeutig erkennen lassen.

## Was danach möglich wird

- Integrationstests, die Buchungen anlegen (bisher nicht ausführbar)
- die additive Migration für `cardBrand` und `cardLast4`
- die eigene Tabelle für den Zustimmungsnachweis
- `cardGuaranteeRequired` testweise einschalten – **nur** in der
  Testdatenbank, nie in der Produktion
