<?php

namespace App\Services\Channel;

/**
 * Schnittstelle zu einem Vertriebskanal - nach lib/hotel/channel/provider.ts.
 * Bewusst ohne Bezug auf einen konkreten Anbieter: Fuer einen echten Anbieter
 * fehlt die Freigabe; hier wird kein Endpunkt erfunden.
 *
 * AvailabilityPush: {externalPropertyId, externalRoomTypeId, days: [{date, roomsAvailable}]}
 * ExternalBooking: {externalRef, status NEW|MODIFIED|CANCELLED, messageId, externalRoomTypeId,
 *   externalRatePlanId, checkIn, checkOut, adults, children, guest {firstName, lastName, email,
 *   phone, countryCode}, totalAmount, currency, source, note}
 */
interface ChannelProvider
{
    public function name(): string;

    /** @return array{accepted: bool, reference: ?string} */
    public function pushAvailability(array $push): array;

    /** @return list<array> */
    public function fetchBookings(string $sinceIso): array;

    /** Signatur und Aufbau pruefen; null = nichts uebernehmen. */
    public function readWebhook(string $rawBody, ?string $signature): ?array;
}
