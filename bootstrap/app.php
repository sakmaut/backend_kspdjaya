<?php

use App\Http\Middleware\CheckUserAccess;
use App\Http\Middleware\HandleCors;
use App\Http\Middleware\TimeAccessMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(HandleCors::class);
        $middleware->throttleApi();
        $middleware->alias([
            'check.access' => CheckUserAccess::class,
            'time.access' => TimeAccessMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e): bool {
            if ($request->header('X-Inertia')) {
                return false;
            }

            return $request->expectsJson() || (
                !$request->is('/') &&
                !$request->is('login') &&
                !$request->is('dashboard*') &&
                !$request->is('credits*') &&
                !$request->is('web/*') &&
                !$request->is('monitoring/*')
            );
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            return response()->json(['message' => 'Authentcated'], 405);
        });
    })->create();
