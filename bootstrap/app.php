<?php

use App\Http\Middleware\CheckAdminRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Trust only configured proxy CIDRs (config/trustedproxy.php) and only X-Forwarded-For + Proto.
        // This resolves real client IPs behind Render/Cloudflare while blocking X-Forwarded-For spoofing.
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        );
        // HandleCors অবশ্যই সবার আগে বা সবার উপরে থাকা ভালো
        $middleware->append(HandleCors::class);
        $middleware->validateCsrfTokens(except: [
            'api/sslcommerz/ipn',
            'api/sslcommerz/callback/*',
        ]);

        $middleware->alias([
            'admin' => CheckAdminRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
