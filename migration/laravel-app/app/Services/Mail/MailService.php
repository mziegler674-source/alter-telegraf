<?php

namespace App\Services\Mail;

use App\Domain\Support\Js;
use App\Http\Admin\ApiRow;
use App\Models\EmailLog;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Zentraler Mailversand - nach lib/mail/service.ts der Quelle.
 *
 * Wichtigste Eigenschaft: send() wirft NIE. Ein Ausfall des Mailservers darf
 * eine gespeicherte Buchung oder Reservierung nicht gefaehrden. Jeder
 * Versuch steht im Versandprotokoll (email_logs) - ohne Mailtext und ohne
 * Zugangsdaten - und kann in der Verwaltung erneut angestossen werden.
 *
 * Versandweg (statt nodemailer/MAIL_TRANSPORT der Quelle) ist der Laravel-
 * Mailer aus MAIL_MAILER:
 *   smtp       nur wenn MAIL_HOST und MAIL_FROM_ADDRESS gesetzt sind; ausser
 *              fuer einen lokalen Testserver (Mailpit) auch MAIL_USERNAME
 *              und MAIL_PASSWORD. Sonst SKIPPED ("nicht eingerichtet").
 *   log/array  Entwicklung und Tests: nichts verlaesst den Rechner (wie der
 *              Mock-Transport der Quelle).
 */
class MailService
{
    public const TYPES = [
        'HOTEL_BOOKING_CONFIRMATION' => 'HOTEL_BOOKING_CONFIRMATION',
        'RESTAURANT_RESERVATION_RECEIVED' => 'RESTAURANT_RESERVATION_RECEIVED',
        'RESTAURANT_RESERVATION_CONFIRMED' => 'RESTAURANT_RESERVATION_CONFIRMED',
        'RESTAURANT_RESERVATION_OPERATOR' => 'RESTAURANT_RESERVATION_OPERATOR',
    ];

    public const SUBJECT_HOTEL_BOOKING = 'HOTEL_BOOKING';

    public const SUBJECT_RESTAURANT_RESERVATION = 'RESTAURANT_RESERVATION';

    private const EMAIL_PATTERN = '/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/u';

    private const LOCAL_HOSTS = ['127.0.0.1', 'localhost', '::1', 'mailpit'];

    /**
     * @param  array{type: string, to: string, subject: string, html: string, text: string, replyTo?: ?string, subjectType?: ?string, subjectId?: ?int}  $input
     * @return array{status: string, transport: ?string, messageId: ?string, error: ?string, attempt: int, logId: ?int}
     */
    public function send(array $input): array
    {
        $attempt = $this->nextAttempt($input);
        $basis = ['transport' => null, 'messageId' => null, 'error' => null, 'attempt' => $attempt];
        $to = Js::trim($input['to']);

        if (! preg_match(self::EMAIL_PATTERN, $to)) {
            $result = $basis + ['status' => 'FAILED'];
            $result['error'] = $to !== '' ? 'Die Empfängeradresse ist ungültig.' : 'Es ist keine Empfängeradresse hinterlegt.';

            return $result + ['logId' => $this->writeLog($input, $result)];
        }

        $mailer = $this->mailerName();

        if ($mailer === null) {
            $missing = implode(', ', $this->missingSettings());
            Log::warning('Mailversand nicht eingerichtet. Fehlende Variablen: '.($missing !== '' ? $missing : '-'));

            $result = $basis + ['status' => 'SKIPPED'];
            $result['error'] = 'Mailversand ist nicht eingerichtet ('.($missing !== '' ? $missing : 'SMTP').').';

            return $result + ['logId' => $this->writeLog($input, $result)];
        }

        try {
            $sent = Mail::mailer($mailer)->send([], [], function (Message $message) use ($input, $to) {
                $message->to($to)->subject($input['subject'])->html($input['html'])->text($input['text']);

                $replyTo = $input['replyTo'] ?? null;
                $fallback = config('mail.reply_to.address');

                if (is_string($replyTo) && $replyTo !== '') {
                    $message->replyTo($replyTo);
                } elseif (is_string($fallback) && $fallback !== '') {
                    $message->replyTo($fallback);
                }
            });

            $result = $basis;
            $result['status'] = 'SENT';
            $result['transport'] = $mailer;
            $result['messageId'] = $sent?->getMessageId();

            return $result + ['logId' => $this->writeLog($input, $result)];
        } catch (Throwable $e) {
            $meldung = $this->readable($e);
            Log::error("Mailversand fehlgeschlagen ({$input['type']}): {$meldung}");

            $result = $basis;
            $result['status'] = 'FAILED';
            $result['transport'] = $mailer;
            $result['error'] = $meldung;

            return $result + ['logId' => $this->writeLog($input, $result)];
        }
    }

    /** Ist ein Versandweg eingerichtet? Liefert den Mailer-Namen oder null. */
    public function mailerName(): ?string
    {
        $mailer = (string) config('mail.default');

        if ($mailer === '') {
            return null;
        }

        return $this->missingSettings() === [] ? $mailer : null;
    }

    /** Welche Pflichtwerte fehlen? Nur Namen, niemals Werte. */
    public function missingSettings(): array
    {
        $mailer = (string) config('mail.default');
        $smtp = (array) config("mail.mailers.{$mailer}", []);

        if (config("mail.mailers.{$mailer}") === null) {
            return ['MAIL_MAILER'];
        }

        if (($smtp['transport'] ?? null) !== 'smtp') {
            // Auch ohne SMTP braucht jede Mail einen Absender.
            return trim((string) config('mail.from.address')) === '' ? ['MAIL_FROM_ADDRESS'] : [];
        }

        $host = trim((string) ($smtp['host'] ?? ''));
        $missing = [];

        if ($host === '') {
            $missing[] = 'MAIL_HOST';
        }

        if (! in_array(strtolower($host), self::LOCAL_HOSTS, true)) {
            if (trim((string) ($smtp['username'] ?? '')) === '') {
                $missing[] = 'MAIL_USERNAME';
            }
            if ((string) ($smtp['password'] ?? '') === '') {
                $missing[] = 'MAIL_PASSWORD';
            }
        }

        if (trim((string) config('mail.from.address')) === '') {
            $missing[] = 'MAIL_FROM_ADDRESS';
        }

        return $missing;
    }

    /** Zugangsdaten aus einer Meldung des Mailservers entfernen, dann kuerzen. */
    public function readable(Throwable|string $error): string
    {
        $text = $error instanceof Throwable ? $error->getMessage() : $error;

        return Js::slice($this->redactSecrets($text), 500);
    }

    public function redactSecrets(string $text): string
    {
        $mailer = (string) config('mail.default');
        $password = (string) config("mail.mailers.{$mailer}.password", '');
        $user = (string) config("mail.mailers.{$mailer}.username", '');

        if ($password === '') {
            return $text;
        }

        $secrets = array_filter(
            [$password, base64_encode("{$user}:{$password}"), base64_encode($password)],
            fn ($v) => strlen($v) >= 4,
        );

        foreach ($secrets as $secret) {
            $text = str_replace($secret, '[entfernt]', $text);
        }

        return $text;
    }

    private function nextAttempt(array $input): int
    {
        if (empty($input['subjectType']) || empty($input['subjectId'])) {
            return 1;
        }

        try {
            return EmailLog::query()
                ->where('type', $input['type'])
                ->where('subject_type', $input['subjectType'])
                ->where('subject_id', $input['subjectId'])
                ->count() + 1;
        } catch (Throwable) {
            return 1;
        }
    }

    private function writeLog(array $input, array $result): ?int
    {
        try {
            $row = EmailLog::query()->create([
                'type' => $input['type'],
                'recipient' => $input['to'],
                'subject' => $input['subject'],
                'status' => $result['status'],
                'transport' => $result['transport'],
                'error' => $result['error'],
                'message_id' => $result['messageId'],
                'subject_type' => $input['subjectType'] ?? null,
                'subject_id' => $input['subjectId'] ?? null,
                'attempt' => $result['attempt'],
            ]);

            return (int) $row->id;
        } catch (Throwable $e) {
            // Selbst ein fehlgeschlagenes Protokoll darf den Aufrufer nicht stoeren.
            Log::error('Mail log error: '.$this->readable($e));

            return null;
        }
    }

    /**
     * Der jeweils letzte Versandversuch je Anlass (latestMailStatus der Quelle).
     *
     * @param  list<int>  $subjectIds
     * @return array<int, array{id: int, type: string, recipient: string, subject: string, status: string, error: ?string, attempt: int, createdAt: string}>
     */
    public function latestStatus(string $subjectType, array $subjectIds): array
    {
        if ($subjectIds === []) {
            return [];
        }

        $hits = [];
        $rows = EmailLog::query()
            ->where('subject_type', $subjectType)
            ->whereIn('subject_id', $subjectIds)
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            if ($row->subject_id === null) {
                continue;
            }

            $hits[(int) $row->subject_id] = [
                'id' => (int) $row->id,
                'type' => $row->type,
                'recipient' => $row->recipient,
                'subject' => $row->subject,
                'status' => $row->status,
                'error' => $row->error,
                'attempt' => (int) $row->attempt,
                'createdAt' => ApiRow::instant($row->getRawOriginal('created_at')),
            ];
        }

        return $hits;
    }
}
