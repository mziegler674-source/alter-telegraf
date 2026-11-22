<?php

namespace App\Http\Admin;

use App\Exceptions\HttpError;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Anmeldung und Rolle fuer die JSON-Endpunkte der Verwaltung - nach
 * requireAdmin()/requireHotelAdmin() aus lib/admin-api.ts. Das Konto wird
 * bei jedem Aufruf aus der Datenbank geladen (Laravel-Sitzung), die Rolle
 * bei jedem Aufruf geprueft.
 */
final class AdminAuth
{
    /** requireAdmin(roles): 401 ohne Anmeldung, 403 ohne passende Rolle. */
    public static function require(Request $request, array $roles = User::ROLES): User
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            throw new HttpError(401, 'Nicht angemeldet.');
        }

        if (! in_array($user->role, $roles, true) || ! in_array($user->role, User::ROLES, true)) {
            throw new HttpError(403, 'Für diesen Bereich fehlt die Berechtigung.');
        }

        return $user;
    }

    /** requireHotelAdmin(): nur die Rolle admin. */
    public static function hotel(Request $request): User
    {
        return self::require($request, [User::ROLE_ADMIN]);
    }

    /**
     * getAuthenticatedUser() der aelteren Restaurant-Endpunkte (Reservierungen,
     * Menuevorlagen): ohne Anmeldung ODER mit unbekannter Rolle -> null, der
     * Endpunkt antwortet dann 401 "Nicht angemeldet.".
     */
    public static function legacy(Request $request): ?User
    {
        /** @var User|null $user */
        $user = $request->user();

        return $user !== null && in_array($user->role, User::ROLES, true) ? $user : null;
    }
}
