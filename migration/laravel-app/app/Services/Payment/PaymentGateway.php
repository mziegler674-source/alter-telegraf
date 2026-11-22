<?php

namespace App\Services\Payment;

use RuntimeException;

/**
 * Liefert den eingerichteten Zahlungsanbieter oder null (getPaymentProvider
 * der Quelle). Erst beim Aufruf erzeugt - ein fehlender Schluessel bricht nie
 * den Start der Anwendung ab.
 *
 * Schutz: Ein Live-Schluessel (sk_live_) wird abgewiesen, solange
 * STRIPE_ALLOW_LIVE nicht ausdruecklich "true" ist. In dieser Entwicklungs-
 * phase ist ausschliesslich der Testmodus (sk_test_) vorgesehen.
 *
 * Tests ersetzen den Anbieter ueber PaymentGateway::fake().
 */
class PaymentGateway
{
    private ?PaymentProvider $override = null;

    private bool $faked = false;

    public function configured(): bool
    {
        if ($this->faked) {
            return $this->override !== null;
        }

        $cfg = (array) config('services.stripe');

        return (bool) ($cfg['secret'] ?? null) && (bool) ($cfg['publishable'] ?? null) && (bool) ($cfg['webhook_secret'] ?? null);
    }

    public function provider(): ?PaymentProvider
    {
        if ($this->faked) {
            return $this->override;
        }

        if (! $this->configured()) {
            return null;
        }

        $cfg = (array) config('services.stripe');
        $secret = (string) $cfg['secret'];

        if (str_starts_with($secret, 'sk_live_') && ! ($cfg['allow_live'] ?? false)) {
            throw new RuntimeException('Es ist ein Stripe-Live-Schlüssel hinterlegt. Für den Testbetrieb bitte einen sk_test_-Schlüssel verwenden.');
        }

        return new StripeProvider($secret, (string) $cfg['publishable'], (string) $cfg['webhook_secret']);
    }

    /** Nur fuer Tests: festen Anbieter (oder keinen) verwenden. */
    public function fake(?PaymentProvider $provider): void
    {
        $this->faked = true;
        $this->override = $provider;
    }
}
