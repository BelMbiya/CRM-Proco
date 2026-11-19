<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureTwoFactorEnrolled;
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
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum en mode SPA : session + CSRF pour les requêtes venant du front déclaré.
        $middleware->statefulApi();
        $middleware->append(SecurityHeaders::class);
        $middleware->alias([
            'account.active' => EnsureAccountIsActive::class,
            'two-factor.enrolled' => EnsureTwoFactorEnrolled::class,
        ]);
        // Proxys de confiance : configurés dans AppServiceProvider (la config n'est pas encore chargée ici).
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request): bool => $request->is('v1', 'v1/*', 'sanctum/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen($isApi);

        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            // Une réponse déjà construite (HttpResponseException) est renvoyée telle quelle.
            if (! $isApi($request) || $e instanceof HttpResponseException) {
                return null;
            }

            app(AccessDeniedRecorder::class)->recordIfDenied($e, $request);

            return (new ProblemDetailsRenderer((bool) config('app.debug')))->render($e, $request);
        });
    })->create();
