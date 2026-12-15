<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Services\AuthService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');

        $middleware->redirectUsersTo(fn (Request $request): string => app(AuthService::class)->homeUrl($request->user()));
        $middleware->web(append: [
            EnsureUserIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request): ?Response {
            if ($exception->getStatusCode() !== 404 || ! $request->routeIs('orders.payment.*') || $request->expectsJson()) {
                return null;
            }

            return response()->view('errors.order-not-found', [], 404)->header('Cache-Control', 'private, no-store');
        });
    })->create();
