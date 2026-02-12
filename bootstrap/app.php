<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {

        // ── 401 Unauthenticated ────────────────────────────
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'ok'    => false,
                    'error' => [
                        'code'    => 'UNAUTHENTICATED',
                        'message' => 'You must be logged in to access this resource.',
                    ],
                ], 401);
            }
        });

        // ── 404 Model Not Found (route model binding) ─────
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                // If the cause was a missing model, tailor the message
                $previous = $e->getPrevious();
                if ($previous instanceof ModelNotFoundException) {
                    // e.g. "App\Models\Project" → "Project"
                    $model = class_basename($previous->getModel());

                    return response()->json([
                        'ok'    => false,
                        'error' => [
                            'code'    => 'NOT_FOUND',
                            'message' => "{$model} not found.",
                        ],
                    ], 404);
                }

                // Generic 404 (wrong URL, etc.)
                return response()->json([
                    'ok'    => false,
                    'error' => [
                        'code'    => 'NOT_FOUND',
                        'message' => 'The requested resource was not found.',
                    ],
                ], 404);
            }
        });

    })->create();
