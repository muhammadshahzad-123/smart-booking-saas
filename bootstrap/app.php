<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust reverse proxies (Render, Cloudflare, load balancers) for HTTPS termination
        $middleware->trustProxies(at: '*');

        // Global Web Middleware Stack
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\EnsureBusinessIsSetup::class,
        ]);

        // TACTICAL ALIASES: Registering our Security Handshakes
        // This allows you to use 'admin' or 'customer' directly in your routes
        $middleware->alias([
            'admin' => \App\Http\Middleware\CheckIfAdmin::class,
            'super_admin' => \App\Http\Middleware\CheckIfSuperAdmin::class,
            'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        ]);

        // Ensure stateful requests for SPA architecture
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Clinical Error Handling for API Nodes
        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) => $request->is('api/*'),
        );

        // Branded error pages. Local/testing keep Laravel's debug output, and JSON
        // endpoints (e.g. /api/available-slots) keep returning JSON.
        $exceptions->respond(function (SymfonyResponse $response, Throwable $exception, Request $request) {
            $status = $response->getStatusCode();

            // Expired CSRF token (session timed out): send the user back instead of a dead-end page.
            if ($status === 419) {
                return back()->with('error', 'Your session expired. Please try again.');
            }

            $isJsonRequest = $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'));

            if (
                ! app()->environment(['local', 'testing'])
                && ! $isJsonRequest
                && in_array($status, [403, 404, 500, 503], true)
            ) {
                return Inertia::render('Error', ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            return $response;
        });
    })->create();