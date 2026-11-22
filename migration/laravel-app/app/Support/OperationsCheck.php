<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pruefung der Betriebsbereitschaft (Etappe 11, `php artisan betrieb:pruefen`).
 *
 * Rein lesend. Gibt niemals Werte von Geheimnissen aus - nur, ob etwas
 * gesetzt ist und ob es zulaessig aussieht. FEHLER verhindert den Go-live,
 * WARNUNG verlangt eine bewusste Entscheidung.
 */
class OperationsCheck
{
    public const OK = 'OK';

    public const WARN = 'WARNUNG';

    public const FAIL = 'FEHLER';

    public const REQUIRED_EXTENSIONS = ['bcmath', 'intl', 'pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'ctype', 'tokenizer', 'xml', 'curl'];

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $results = [];

    /** @return list<array{0: string, 1: string, 2: string}> [Stufe, Bereich, Meldung] */
    public function run(): array
    {
        $this->results = [];
        $this->application();
        $this->php();
        $this->database();
        $this->mail();
        $this->payment();
        $this->channelAndCron();
        $this->backup();
        $this->files();

        return $this->results;
    }

    private function add(string $level, string $area, string $message): void
    {
        $this->results[] = [$level, $area, $message];
    }

    private function check(bool $ok, string $area, string $good, string $bad, string $failLevel = self::FAIL): void
    {
        $this->add($ok ? self::OK : $failLevel, $area, $ok ? $good : $bad);
    }

    private function application(): void
    {
        $this->check(app()->environment(['production', 'staging']), 'Anwendung', 'APP_ENV='.app()->environment(), 'APP_ENV ist nicht "production" bzw. "staging".');
        $this->check(! config('app.debug'), 'Anwendung', 'APP_DEBUG aus', 'APP_DEBUG ist eingeschaltet - Fehlerseiten zeigen dann Interna.');
        $this->check(filled(config('app.key')), 'Anwendung', 'APP_KEY gesetzt', 'APP_KEY fehlt (php artisan key:generate). Ein Wechsel beendet alle Sitzungen.');
        $url = (string) config('app.url');
        $this->check(str_starts_with($url, 'https://'), 'Anwendung', 'APP_URL mit https', 'APP_URL beginnt nicht mit https:// (Canonical, Sitemap, Links in Mails).');
        $level = strtolower((string) config('logging.channels.'.config('logging.default').'.level', config('logging.channels.single.level', 'debug')));
        $this->check(! in_array($level, ['debug', 'info'], true), 'Protokoll', "LOG_LEVEL={$level}", "LOG_LEVEL={$level} - in Produktion mindestens warning.", self::WARN);
        $this->check(config('session.secure') === true, 'Sitzung', 'Cookie nur ueber HTTPS (Secure)', 'Sitzungscookie ohne Secure.');
        $this->check(config('session.driver') === 'database', 'Sitzung', 'Sitzungen in der Datenbank', 'SESSION_DRIVER ist nicht "database" (serverseitige Sitzungen erwartet).', self::WARN);
        $this->check(filled(config('trustedproxy.proxies')), 'Proxy', 'TRUSTED_PROXIES gesetzt',
            'TRUSTED_PROXIES leer. Hinter einem Proxy des Hosters teilen sich sonst alle Gaeste die Missbrauchsgrenzen, HTTPS wird nicht erkannt. Ohne Proxy: so lassen.', self::WARN);
    }

    private function php(): void
    {
        $this->check(version_compare(PHP_VERSION, '8.3.0', '>='), 'PHP', 'PHP '.PHP_VERSION, 'PHP '.PHP_VERSION.' - mindestens 8.3 erforderlich.');
        $missing = array_values(array_filter(self::REQUIRED_EXTENSIONS, fn ($e) => ! extension_loaded($e)));
        $this->check($missing === [], 'PHP', 'Erweiterungen vollstaendig', 'Fehlende PHP-Erweiterungen: '.implode(', ', $missing).'.');
        // Bilder bis 6 MB, Karten-PDFs bis 4 MB (docs/HOSTING.md)
        [$uploadRaw, $postRaw] = [$this->ini('upload_max_filesize'), $this->ini('post_max_size')];
        $upload = self::iniBytes($uploadRaw);
        $post = self::iniBytes($postRaw);
        $this->check($upload >= 8 * 1048576 && ($post === 0 || $post >= 10 * 1048576), 'PHP',
            "Upload-Grenzen ausreichend (upload_max_filesize {$uploadRaw}, post_max_size {$postRaw})",
            "Upload-Grenzen zu klein (upload_max_filesize {$uploadRaw}, post_max_size {$postRaw}): mindestens 8M bzw. 10M, sonst scheitern Zimmerbilder bis 6 MB.");
    }

    private function database(): void
    {
        try {
            $version = (string) DB::selectOne('select version() as v')->v;
            $vars = DB::selectOne('select @@max_allowed_packet as packet, @@session.time_zone as tz, @@collation_connection as coll, @@character_set_database as charset');
            $dbColl = (string) DB::selectOne('select default_collation_name as c from information_schema.schemata where schema_name = database()')->c;
        } catch (Throwable $e) {
            $this->add(self::FAIL, 'Datenbank', 'Keine Verbindung zur Datenbank ('.class_basename($e).').');

            return;
        }

        $this->check(version_compare(preg_replace('/[^0-9.].*$/', '', $version), '8.0.16', '>='), 'Datenbank', "MySQL {$version}", "MySQL {$version} - mindestens 8.0.16 (CHECK-Constraints).");
        $this->check((int) $vars->packet >= 8 * 1024 * 1024, 'Datenbank', 'max_allowed_packet '.intdiv((int) $vars->packet, 1048576).' MB',
            'max_allowed_packet '.intdiv((int) $vars->packet, 1048576).' MB - mindestens 8 MB fuer Zimmerbilder (6 MB) und Karten (4 MB).');
        $this->check($dbColl === 'utf8mb4_0900_as_cs' && $vars->coll === 'utf8mb4_0900_as_cs', 'Datenbank', 'Kollation utf8mb4_0900_as_cs',
            "Kollation Datenbank {$dbColl}, Verbindung {$vars->coll} - erwartet utf8mb4_0900_as_cs (Gross/Klein wie PostgreSQL).");
        $this->check(in_array($vars->tz, ['+00:00', 'UTC'], true), 'Datenbank', 'Sitzungszeitzone UTC', "Sitzungszeitzone {$vars->tz} - erwartet UTC.");
    }

    private function mail(): void
    {
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['log', 'array'], true)) {
            $this->add(self::FAIL, 'E-Mail', "MAIL_MAILER={$mailer}: Es wird nichts versendet, bei \"log\" stehen Mailtexte mit Gastdaten im Protokoll.");

            return;
        }
        $smtp = (array) config('mail.mailers.smtp');
        $missing = array_keys(array_filter(['MAIL_HOST' => $smtp['host'] ?? null, 'MAIL_USERNAME' => $smtp['username'] ?? null, 'MAIL_PASSWORD' => $smtp['password'] ?? null, 'MAIL_FROM_ADDRESS' => config('mail.from.address')], fn ($v) => blank($v)));
        $this->check($missing === [], 'E-Mail', 'SMTP vollstaendig eingerichtet', 'Es fehlt: '.implode(', ', $missing).' - ohne sie werden Mails nur protokolliert (SKIPPED).');
        $implicit = ($smtp['scheme'] ?? null) === 'smtps' || (int) ($smtp['port'] ?? 0) === 465;
        $this->check($implicit || (bool) ($smtp['require_tls'] ?? false), 'E-Mail', $implicit ? 'TLS (smtps)' : 'STARTTLS erzwungen', 'STARTTLS ist nicht erzwungen (MAIL_REQUIRE_TLS) - Zugangsdaten gingen im Klartext.');
        $this->check(filled(config('mail.reservation_notification')), 'E-Mail', 'Betriebsadresse fuer Reservierungen gesetzt',
            'RESERVATION_NOTIFICATION_EMAIL leer - der Betrieb erhaelt keine Mail zu neuen Tischreservierungen.', self::WARN);
    }

    private function payment(): void
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '') {
            $this->add(self::WARN, 'Zahlung', 'Kein Stripe-Schluessel: Tarife mit Kartengarantie sind nicht buchbar (503). Ohne Kartengarantie laeuft alles.');

            return;
        }
        $live = str_starts_with($secret, 'sk_live_');
        $public = (string) config('services.stripe.publishable');
        $this->check(str_starts_with($secret, 'sk_test_') || $live, 'Zahlung', 'Stripe-Schluessel im erwarteten Format', 'STRIPE_SECRET_KEY hat kein bekanntes Format (sk_test_/sk_live_).');
        $this->check($live === str_starts_with($public, 'pk_live_'), 'Zahlung', 'Geheimer und oeffentlicher Schluessel aus demselben Modus', 'STRIPE_SECRET_KEY und STRIPE_PUBLISHABLE_KEY stammen aus verschiedenen Modi (live/test).');
        $this->check(! $live || (bool) config('services.stripe.allow_live'), 'Zahlung', $live ? 'Live-Modus ausdruecklich freigegeben (STRIPE_ALLOW_LIVE)' : 'Testmodus',
            'Live-Schluessel ohne STRIPE_ALLOW_LIVE - wird abgewiesen.');
        $this->check(filled(config('services.stripe.webhook_secret')), 'Zahlung', 'Webhook-Geheimnis gesetzt', 'STRIPE_WEBHOOK_SECRET fehlt - Ereignisse von Stripe werden abgewiesen.');
    }

    private function channelAndCron(): void
    {
        $channel = (array) config('services.channel');
        $set = array_filter([$channel['provider'] ?? null, $channel['property_id'] ?? null, $channel['token'] ?? null, $channel['webhook_secret'] ?? null], fn ($v) => filled($v));
        $this->check(count($set) === 0 || count($set) === 4, 'Kanal', count($set) === 0 ? 'Kein Vertriebskanal (manueller Abgleich)' : 'Vertriebskanal vollstaendig', 'Vertriebskanal nur teilweise eingerichtet (alle vier CHANNEL_* oder keiner).');
        $this->add(self::OK, 'Cron', 'Erforderlich: "* * * * * php artisan schedule:run" (Kanal-Lauf taeglich 04:00 UTC). Alternativ GET /api/cron/channel mit CRON_SECRET.');
    }

    /** Sicherung vor jeder Schemaaenderung (docs/DATENHALTUNG.md) */
    private function backup(): void
    {
        $verify = (string) config('database.backup_verify_database');
        $this->check(str_ends_with($verify, DatabaseGuard::RESTORE_CHECK_SUFFIX), 'Sicherung',
            "Probedatenbank fuer Sicherungen: {$verify}",
            'BACKUP_VERIFY_DATABASE fehlt oder endet nicht auf '.DatabaseGuard::RESTORE_CHECK_SUFFIX.' - ohne gepruefte Sicherung ist kein Update moeglich (betrieb:migrieren).');
        $dir = \App\Support\Persistence\DatabaseBackup::directory();
        $writable = is_dir($dir) ? is_writable($dir) : is_writable(dirname($dir));
        $this->check($writable, 'Sicherung', 'Sicherungsordner beschreibbar', "Sicherungsordner {$dir} nicht beschreibbar.");
        $this->add(self::OK, 'Sicherung', 'Zusaetzlich: Sicherungen regelmaessig ausserhalb des Servers ablegen (Datenschutz: verschluesselt).');
    }

    /** PHP-Einstellung (im Test ersetzbar: upload_max_filesize ist zur Laufzeit nicht aenderbar). */
    protected function ini(string $key): string
    {
        return (string) ini_get($key);
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return $value === '-1' ? PHP_INT_MAX : 0;
        }
        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) { 'g' => $number * 1073741824, 'm' => $number * 1048576, 'k' => $number * 1024, default => $number };
    }

    private function files(): void
    {
        foreach (['storage/framework/sessions', 'storage/framework/views', 'storage/framework/cache', 'storage/logs', 'bootstrap/cache'] as $dir) {
            if (! is_writable(base_path($dir))) {
                $this->add(self::FAIL, 'Dateien', "{$dir} ist nicht beschreibbar.");

                return;
            }
        }
        $this->add(self::OK, 'Dateien', 'storage/ und bootstrap/cache beschreibbar');
        $this->check(is_file(public_path('build/manifest.json')), 'Dateien', 'Assets gebaut (public/build)', 'public/build/manifest.json fehlt - zuerst npm run build (lokal) und mitliefern.');
    }
}
