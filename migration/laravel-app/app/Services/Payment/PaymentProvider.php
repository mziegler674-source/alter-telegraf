<?php

namespace App\Services\Payment;

/**
 * Schnittstelle zum Zahlungsanbieter - nach lib/hotel/payment/provider.ts.
 *
 * Kartennummer, Pruefziffer und Ablaufdatum erreichen diesen Server NIE.
 * Die Karte wird im Browser direkt beim Anbieter erfasst; hier laufen nur
 * dessen Referenzen durch. Eine Kartenhinterlegung ist keine Zahlung und
 * keine Vorautorisierung.
 *
 * StoredCard: {customerRef, methodRef, customerEmail?, reference?, cardBrand?, cardLast4?}
 * ChargeResult: {chargeRef, succeeded, status, outcome: SUCCEEDED|REQUIRES_ACTION|DECLINED, code}
 * WebhookEvent: {id, type, reference, data: {customerRef, methodRef, status}}
 */
interface PaymentProvider
{
    /** Kennzeichen, landet in bookings.payment_provider. */
    public function name(): string;

    /** @return array{clientSecret: string, publishableKey: string, customerRef: string} */
    public function startCardSetup(string $email, string $name, string $reference): array;

    /** Prueft beim Anbieter, ob die Karte wirklich hinterlegt wurde. */
    public function confirmCardSetup(string $setupRef): ?array;

    /**
     * @param  array{card: array, amountInCents: int, currency: string, description: string, idempotencyKey: string}  $input
     * @return array{chargeRef: string, succeeded: bool, status: string, outcome: string, code: ?string}
     */
    public function chargeStoredCard(array $input): array;

    public function releaseStoredCard(array $card): void;

    /** Signatur pruefen; null = nicht echt, verwerfen. */
    public function verifyWebhook(string $rawBody, ?string $signatureHeader): ?array;
}
