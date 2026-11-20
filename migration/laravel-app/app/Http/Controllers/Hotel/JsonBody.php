<?php

namespace App\Http\Controllers\Hotel;

use App\Exceptions\HttpError;
use Illuminate\Http\Request;

/** readBody() aus lib/admin-api.ts: ein JSON-OBJEKT, sonst 400. */
final class JsonBody
{
    public static function read(Request $request): array
    {
        $raw = $request->getContent();

        if (! is_object(json_decode($raw))) {
            throw new HttpError(400, 'Ungültige Anfrage.');
        }

        return (array) json_decode($raw, true);
    }
}
