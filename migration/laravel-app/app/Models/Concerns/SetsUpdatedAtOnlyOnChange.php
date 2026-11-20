<?php

namespace App\Models\Concerns;

/**
 * Zeitstempel mit der Semantik der Quelle: updated_at bleibt NULL, bis ein
 * Datensatz tatsaechlich geaendert wird.
 *
 * Laravel setzt updated_at standardmaessig schon beim Anlegen. In der
 * bestehenden Anwendung bedeutet "updatedAt IS NULL" aber nachweislich
 * "seit der Anlage nie geaendert" (genutzt u. a. in docs/freigaben.md bei
 * der Pruefung echter Buchungen). Diese Aussage bleibt so erhalten.
 */
trait SetsUpdatedAtOnlyOnChange
{
    public function updateTimestamps(): static
    {
        $time = $this->freshTimestamp();

        if (! $this->exists) {
            if (! $this->isDirty(static::CREATED_AT)) {
                $this->setCreatedAt($time);
            }

            return $this;
        }

        if (static::UPDATED_AT !== null && ! $this->isDirty(static::UPDATED_AT)) {
            $this->setUpdatedAt($time);
        }

        return $this;
    }
}
