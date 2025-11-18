<?php

use App\Console\Commands\SyncTranslations;
use App\Http\Middleware\EnsureCustomer;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\TrackReferralSource;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        SyncTranslations::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // Register global middleware that should run for every request
        $middleware->prependToGroup('api', HandleCors::class);
        $middleware->appendToGroup('api', TrackReferralSource::class);

        $middleware->alias([
            'role' => RequireRole::class,
            'permission' => RequirePermission::class,
            'perm' => RequirePermission::class,
            'customer' => EnsureCustomer::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
