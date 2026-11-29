<?php

use App\Http\Middleware\AdminAuth;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TranslateResponse;
use App\Http\Middleware\VersionAssets;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))

    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {

        // Language: resolve the locale after the session has started, and
        // translate the rendered HTML on the way out (see config/languages.php).
        $middleware->web(append: [
            SetLocale::class,
            TranslateResponse::class,
            VersionAssets::class, // ?v=<mtime> on local css/js so edits show up immediately
        ]);

        $middleware->alias([
            'AdminAuth'    => AdminAuth::class,
            'permission'   => CheckPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {

    })
    ->create();
