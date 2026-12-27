<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\EnsurePanelAccess;
use App\Http\Middleware\EnsurePsbFormAccess;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies as BaseTrustProxies;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(BaseTrustProxies::class, TrustProxies::class);
        $middleware->append(SecurityHeaders::class);

        $middleware->validateCsrfTokens(except: [
            'api/telegram/webhook',
        ]);

        $middleware->alias([
            'active' => EnsureActiveUser::class,
            'admin' => EnsureAdminRole::class,
            'panel' => EnsurePanelAccess::class,
            'psb.form' => EnsurePsbFormAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never keep the billing HMAC secret in the session after a failed form submit.
        $exceptions->dontFlash('api_secret');
    })->create();
