<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxiesEnv = env('TRUSTED_PROXIES');
        if ($trustedProxiesEnv !== null && trim((string) $trustedProxiesEnv) !== '') {
            $proxies = trim((string) $trustedProxiesEnv) === '*'
                ? '*'
                : array_map('trim', explode(',', (string) $trustedProxiesEnv));
            $middleware->trustProxies(at: $proxies);
        } elseif (env('APP_ENV', 'production') !== 'production') {
            // Allow local ngrok / dev tunnels in non-production environments; production requires explicit TRUSTED_PROXIES
            $middleware->trustProxies(at: '*');
        }

        $middleware->appendToGroup('web', \App\Http\Middleware\SecurityHeaders::class);
        $middleware->prependToGroup('api', \App\Http\Middleware\ForceJsonResponse::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\CompressApiResponse::class);

        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
            'api.auth' => \App\Http\Middleware\AuthenticateApiToken::class,
            'api.role' => \App\Http\Middleware\ApiCheckRole::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'webhooks/clickup',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
