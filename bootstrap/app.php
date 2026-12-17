<?php

use App\Exceptions\SyncException;
use App\Http\Middleware\EnsureActiveDevice;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['device' => EnsureActiveDevice::class]);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // The API returns keys, not texts.
        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->is('api/*')
            ? response()->json(['error' => 'sync.unauthenticated'], 401)
            : null);
        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $request->is('api/*')
            ? response()->json(['error' => 'sync.too_many_requests'], 429, $e->getHeaders())
            : null);

        // Everything else under api/* becomes a key too (never a message or stack trace).
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') || $e instanceof SyncException || $e instanceof ValidationException || $e instanceof HttpResponseException) {
                return null;
            }

            return match (true) {
                $e instanceof NotFoundHttpException, $e instanceof ModelNotFoundException => response()->json(['error' => 'sync.not_found'], 404),
                $e instanceof MethodNotAllowedHttpException => response()->json(['error' => 'sync.method_not_allowed'], 405, $e->getHeaders()),
                $e instanceof HttpExceptionInterface => response()->json(['error' => 'sync.http_error'], $e->getStatusCode(), $e->getHeaders()),
                default => response()->json(['error' => 'sync.server_error'], 500),
            };
        });
    })->create();
