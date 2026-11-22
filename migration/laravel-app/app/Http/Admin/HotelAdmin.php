<?php

namespace App\Http\Admin;

use App\Exceptions\HttpError;
use App\Models\Hotel;

/**
 * getHotel()/requireHotel() aus lib/hotel/admin-api.ts: Das System
 * verwaltet genau ein Haus (das mit der kleinsten ID).
 */
final class HotelAdmin
{
    /** Gemeinsame Navigation der Hotelverwaltung (HOTEL_NAV). */
    public const NAV = [
        ['href' => '/admin/hotel', 'label' => 'Übersicht', 'ready' => true],
        ['href' => '/admin/hotel/einstellungen', 'label' => 'Hotel', 'ready' => true],
        ['href' => '/admin/hotel/zimmerarten', 'label' => 'Zimmerarten', 'ready' => true],
        ['href' => '/admin/hotel/zimmer', 'label' => 'Zimmer', 'ready' => true],
        ['href' => '/admin/hotel/ausstattung', 'label' => 'Ausstattung', 'ready' => true],
        ['href' => '/admin/hotel/preise', 'label' => 'Preise', 'ready' => true],
        ['href' => '/admin/hotel/preiskalender', 'label' => 'Preiskalender', 'ready' => true],
        ['href' => '/admin/hotel/stornobedingungen', 'label' => 'Stornobedingungen', 'ready' => true],
        ['href' => '/admin/hotel/promotions', 'label' => 'Promotions', 'ready' => true],
        ['href' => '/admin/hotel/buchungen', 'label' => 'Buchungen', 'ready' => true],
        ['href' => '/admin/hotel/gaeste', 'label' => 'Gäste', 'ready' => true],
        ['href' => '/admin/hotel/kalender', 'label' => 'Kalender', 'ready' => true],
        ['href' => '/admin/hotel/kanaele', 'label' => 'Kanäle', 'ready' => true],
    ];

    public const ROOM_STATUSES = ['CLEAN', 'DIRTY', 'INSPECTED', 'OUT_OF_SERVICE'];

    public const ROOM_STATUS_LABELS = ['CLEAN' => 'Sauber', 'DIRTY' => 'Zu reinigen', 'INSPECTED' => 'Kontrolliert', 'OUT_OF_SERVICE' => 'Außer Betrieb'];

    public static function hotel(): ?Hotel
    {
        return Hotel::query()->orderBy('id')->first();
    }

    public static function requireHotel(): Hotel
    {
        return self::hotel() ?? throw new HttpError(409, 'Bitte zuerst die Hotel-Stammdaten unter „Hotel“ speichern.');
    }

    /** Zeitstempel fuer updatedAt: nowInstant() der Quelle, als MySQL-DATETIME(6) in UTC. */
    public static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
    }
}
