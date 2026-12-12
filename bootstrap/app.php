<?php

use App\Http\Middleware\SetSecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )

    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('admin', 'admin/*')) {
                return route('admin.login');
            }

            if ($request->is('student', 'student/*')) {
                return route('student.login');
            }

            return route('student.login');
        });

        $middleware->append(SetSecurityHeaders::class);
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PROTO
        );

        $middleware->trustHosts(
            at: fn () => app()->environment('production')
                ? array_map(static fn (string $host): string => '^'.preg_quote($host, '/').'$', config('app.trusted_hosts'))
                : ['^.*$'],
            subdomains: false
        );
    })

    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token', 'review_token']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
