<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prueft Anmeldung UND Rolle - serverseitig fuer jede Admin-Route.
 *
 * Verhalten wie in der Quelle (app/admin/layout.tsx, app/admin/hotel/layout.tsx,
 * lib/admin-api.ts requireAdmin):
 *
 *   nicht angemeldet       Seite: -> /login       JSON: 401
 *   unbekannte Rolle       Seite: -> /login       JSON: 403
 *   Rolle nicht zulaessig  Seite: -> /admin       JSON: 403
 *
 * Eine unbekannte Rolle beendet zusaetzlich die Sitzung, damit /login nicht
 * sofort wieder nach /admin weiterleitet.
 *
 * Verwendung: ->middleware('role:admin') oder ->middleware('role:admin,employee')
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $roles = $roles === [] ? User::ROLES : $roles;

        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            return $request->expectsJson()
                ? response()->json(['error' => 'Nicht angemeldet.'], 401)
                : redirect()->guest('/login');
        }

        if (! in_array($user->role, User::ROLES, true)) {
            if ($request->expectsJson()) {
                return response()->json(['error' => 'Für diesen Bereich fehlt die Berechtigung.'], 403);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login');
        }

        if (! $user->hasRole(...$roles)) {
            return $request->expectsJson()
                ? response()->json(['error' => 'Für diesen Bereich fehlt die Berechtigung.'], 403)
                : redirect('/admin');
        }

        return $next($request);
    }
}
