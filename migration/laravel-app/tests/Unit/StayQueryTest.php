<?php

namespace Tests\Unit;

use App\Domain\Hotel\Stay;
use App\Exceptions\HttpError;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Bewusste Abweichung von der Quelle: Kalendertage, die es nicht gibt,
 * werden schon bei der Eingabe abgewiesen (Quelle: spaeter Serverfehler).
 */
class StayQueryTest extends TestCase
{
    #[Test]
    public function nicht_existierende_kalendertage_werden_abgewiesen(): void
    {
        foreach (['2027-02-30', '2027-04-31', '2027-02-29'] as $date) {
            try {
                Stay::parseQuery(['checkIn' => $date, 'checkOut' => '2027-05-10', 'adults' => 1]);
                $this->fail("{$date} wurde angenommen");
            } catch (HttpError $e) {
                $this->assertSame(400, $e->status);
                $this->assertSame('Die Datumsangaben sind ungültig.', $e->getMessage());
            }
        }

        $this->assertSame('2028-02-29', Stay::parseQuery(['checkIn' => '2028-02-29', 'checkOut' => '2028-03-01', 'adults' => 1])['checkIn'], 'Schalttag ist gueltig');
    }
}
