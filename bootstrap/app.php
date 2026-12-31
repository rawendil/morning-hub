<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleLocale;
use App\Http\Middleware\RedirectToCanonicalHost;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Log;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'locale']);

        $middleware->web(prepend: [
            RedirectToCanonicalHost::class,
        ], append: [
            HandleAppearance::class,
            HandleLocale::class,
        ]);

        $middleware->api(append: [
            HandleLocale::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        $exceptions->dontFlash([
            'api_token',
            'password',
            'password_confirmation',
        ]);

        $exceptions->reportable(function (AuthorizationException $e): void {
            Log::channel('security')->warning('Authorization denied', [
                'user_id' => auth()->id(),
                'url' => request()->fullUrl(),
                'method' => request()->method(),
                'ip' => request()->ip(),
            ]);
        });
    })->create();
