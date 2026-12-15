<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureTwoFactorEnrolled;
use App\Http\Middleware\LogRequest;
use App\Http\Middleware\RecordRequestMetrics;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Problems\ProblemDetailsRenderer;
use App\Services\Audit\AccessDeniedRecorder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'v1',
    )
    // Temps réel (US-2.4) : POST /v1/broadcasting/auth, avec la session Sanctum du front.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'v1', 'middleware' => ['api', 'auth:sanctum', 'account.active']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum en mode SPA : session + CSRF pour les requêtes venant du front déclaré.
        $middleware->statefulApi();
        // Observabilité (US-4.1) : identifiant de corrélation en tout premier, journal après la réponse.
        $middleware->prepend(AssignRequestId::class);
        $middleware->append(LogRequest::class);
        $middleware->append(RecordRequestMetrics::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->alias([
            'account.active' => EnsureAccountIsActive::class,
            'two-factor.enrolled' => EnsureTwoFactorEnrolled::class,
            'password.changed' => EnsurePasswordChanged::class,
        ]);
        // API pure, sans page de connexion : un invité reçoit un 401 problem+json, jamais une
        // redirection (sinon « Route [login] not defined » → 500 sur une navigation directe).
        $middleware->redirectGuestsTo(fn () => null);
        // Proxys de confiance : configurés dans AppServiceProvider (la config n'est pas encore chargée ici).
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API pure : toute erreur, quelle que soit l'URL ou l'en-tête Accept, est un document RFC 9457.
        // Aucune page d'erreur HTML (ni trace, ni version du framework) n'est jamais servie.
        $exceptions->shouldRenderJsonWhen(fn () => true);

        $exceptions->render(function (Throwable $e, Request $request) {
            // Une réponse déjà construite (HttpResponseException) est renvoyée telle quelle.
            if ($e instanceof HttpResponseException) {
                return null;
            }

            app(AccessDeniedRecorder::class)->recordIfDenied($e, $request);

            return (new ProblemDetailsRenderer((bool) config('app.debug')))->render($e, $request);
        });
    })->create();
