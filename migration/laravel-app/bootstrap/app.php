<?php

use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Oeffentliche Seiten OHNE Sitzung und OHNE Cookie. Die
        // Datenschutzerklaerung der Quelle sagt: "Fuer Gaeste der oeffentlichen
        // Seiten wird kein Cookie gesetzt." (app/datenschutz/page.tsx)
        then: function () {
            \Illuminate\Support\Facades\Route::middleware('public')->group(__DIR__.'/../routes/public.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);

        $middleware->group('public', [
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);

        // Etappe 9: Sicherheitsheader fuer jede Antwort (Seiten, JSON, Dateien, Fehler).
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Wie in der Quelle: ohne Anmeldung -> /login, angemeldet auf /login -> /admin
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/admin');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Keine Passwoerter oder Kartenangaben in Fehlerprotokollen.
        $exceptions->dontFlash(['password', 'password_confirmation', 'card_number', 'cvc']);

        // Fachliche Fehler (HttpError) sind erwartete Antworten, kein Log-Eintrag.
        $exceptions->dontReport([\App\Exceptions\HttpError::class]);

        // Wie handle() in lib/admin-api.ts der Quelle - nur fuer /api/*:
        //   Unique-Verletzung -> 409, alles Unerwartete -> 500 ohne Details.
        $exceptions->render(function (\Illuminate\Database\QueryException $e, Request $request) {
            if ($request->is('api/*') && (int) ($e->errorInfo[1] ?? 0) === 1062) {
                return response()->json(['error' => 'Ein Eintrag mit diesem Wert existiert bereits.'], 409);
            }
        });

        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($request->is('api/*') && ! config('app.debug')
                && ! $e instanceof \App\Exceptions\HttpError
                && ! $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                && ! $e instanceof \Illuminate\Validation\ValidationException
                && ! $e instanceof \Illuminate\Session\TokenMismatchException) {
                return response()->json(['error' => 'Die Aktion konnte nicht ausgeführt werden.'], 500);
            }
        });
    })->create();
