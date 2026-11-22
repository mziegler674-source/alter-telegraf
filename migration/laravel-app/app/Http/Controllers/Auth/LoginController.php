<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anmeldung der Verwaltung. Uebertragen aus app/api/auth/login/route.ts.
 *
 * - Zwei Grenzen gegen das Durchprobieren von Passwoertern:
 *     je Aufrufer (IP):  10 Versuche in 10 Minuten
 *     je Konto (E-Mail):  5 Versuche in 10 Minuten
 *   Gezaehlt wird jeder Versuch, wie in der Quelle. Anders als dort liegt
 *   der Zaehler im Laravel-Cache (Datenbank) und gilt damit global statt
 *   je Instanz.
 * - Auch bei unbekannter E-Mail wird ein bcrypt-Vergleich ausgefuehrt, damit
 *   die Antwortzeit nicht verraet, welche Adressen es gibt.
 * - Einheitliche Fehlermeldung fuer falsches Passwort und unbekannte Adresse.
 * - Neue Sitzungs-ID nach erfolgreicher Anmeldung (Session Fixation).
 */
class LoginController extends Controller
{
    public const LIMIT_CALLER = 10;

    public const LIMIT_ACCOUNT = 5;

    public const WINDOW_SECONDS = 600;

    /**
     * Gueltiger bcrypt-Hash eines Zufallswertes, gehoert zu keinem Konto.
     * Uebernommen aus der Quelle. Er MUSS gueltig sein, sonst kehrt der
     * Vergleich sofort zurueck und der Zeitunterschied waere messbar.
     */
    private const COMPARISON_HASH = '$2b$12$Qog7cQAiJHgJamMYUoDmEu7KGciZuvav5arRUnmJPRZvzlxYo19mK';

    public function show(): View
    {
        return view('auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse|Response
    {
        $callerKey = 'login-caller:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($callerKey, self::LIMIT_CALLER)) {
            return $this->tooMany(RateLimiter::availableIn($callerKey));
        }
        RateLimiter::hit($callerKey, self::WINDOW_SECONDS);

        $email = (string) $request->validated('email');
        $password = (string) $request->validated('password');

        $accountKey = 'login-account:'.sha1($email);

        if (RateLimiter::tooManyAttempts($accountKey, self::LIMIT_ACCOUNT)) {
            return $this->tooMany(RateLimiter::availableIn($accountKey));
        }
        RateLimiter::hit($accountKey, self::WINDOW_SECONDS);

        $user = User::query()->where('email', $email)->first();

        $valid = Hash::check($password, $user?->password_hash ?? self::COMPARISON_HASH);

        if ($user === null || ! $valid) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'E-Mail oder Passwort ist falsch.']);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->intended('/admin');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    /** POST /api/auth/logout: wie die Quelle immer {success: true}, auch ohne Anmeldung. */
    public function logoutJson(Request $request): \Illuminate\Http\JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['success' => true]);
    }

    private function tooMany(int $retryAfterSeconds): Response
    {
        return response()
            ->view('auth.login', [
                'rateLimited' => 'Zu viele Anmeldeversuche. Bitte in einigen Minuten erneut versuchen.',
            ], 429)
            ->header('Retry-After', (string) max(1, $retryAfterSeconds));
    }
}
