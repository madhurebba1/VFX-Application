<?php

use App\Exceptions\ConflictException;
use App\Exceptions\IntegrationUnavailableException;
use Illuminate\Database\QueryException;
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
        $middleware->throttleApi();
        $middleware->api(append: [
            \App\Http\Middleware\AuthenticateSanctumIfPresent::class,
            \App\Http\Middleware\DisableApiCache::class,
        ]);
        $middleware->alias([
            'capability' => \App\Http\Middleware\EnsureCapability::class,
            'active' => \App\Http\Middleware\EnsureAccountActive::class,
        ]);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') || $request->expectsJson()
            ? null
            : '/admin/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request, \Throwable $exception): bool {
            return $request->is('api/*') || $request->expectsJson();
        });

        $exceptions->render(function (ConflictException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => new stdClass,
                ], 409);
            }
        });

        $exceptions->render(function (IntegrationUnavailableException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => new stdClass,
                ], 503);
            }
        });

        $exceptions->render(function (QueryException $exception, Request $request) {
            $message = $exception->getMessage();
            $locked = str_contains($message, 'database is locked')
                || str_contains($message, 'database table is locked')
                || str_contains($message, 'Lock wait timeout')
                || str_contains($message, 'Deadlock found');

            if ($locked && ($request->is('api/*') || $request->expectsJson())) {
                return response()->json([
                    'message' => 'The payment database is busy. Retry the request.',
                    'errors' => new stdClass,
                    'retryable' => true,
                ], 409);
            }
        });
    })->create();
