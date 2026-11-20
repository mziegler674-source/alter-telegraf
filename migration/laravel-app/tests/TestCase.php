<?php

namespace Tests;

use App\Support\DatabaseGuard;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Vor JEDEM Test: Laufen wir wirklich gegen die Testdatenbank?
     *
     * Zusaetzlich zur Konfigurationspruefung (DatabaseGuard) wird hier die
     * tatsaechlich verbundene Datenbank abgefragt. Erst danach darf ein
     * Trait wie RefreshDatabase das Schema neu anlegen.
     */
    protected function setUpTraits()
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException('Tests laufen nur mit APP_ENV=testing.');
        }

        $connected = DB::connection()->selectOne('SELECT DATABASE() AS db')->db ?? null;

        if ($connected !== DatabaseGuard::TEST_DATABASE) {
            throw new RuntimeException(sprintf(
                'Tests laufen nur gegen %s, verbunden ist %s. Abbruch.',
                DatabaseGuard::TEST_DATABASE,
                var_export($connected, true),
            ));
        }

        $uses = parent::setUpTraits();

        // Blade-Seiten ohne gebaute Vite-Assets testbar machen.
        $this->withoutVite();

        return $uses;
    }
}
