<?php

declare(strict_types=1);

use App\Http\Middleware\CheckTenantApiKey;
use App\Http\Middleware\EnsureAdminUser;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RejectArrayQuery;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->authenticateSessions();
        $middleware->appendToGroup('web', [RejectArrayQuery::class, EnsureUserIsActive::class]);

        $middleware->alias([
            'admin'      => EnsureAdminUser::class,
            'tenant.key' => CheckTenantApiKey::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
