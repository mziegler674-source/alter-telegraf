<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Versandprotokoll. Ohne Mailtext, ohne Zugangsdaten.
 * status: SENT, FAILED, SKIPPED. subject_type/subject_id: lose Referenz.
 */
class EmailLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'attempt' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
