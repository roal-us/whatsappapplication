<?php

use App\Exceptions\ProviderException;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureValidLicense;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::middleware(['throttle:webhooks', SubstituteBindings::class])->group(__DIR__.'/../routes/webhooks.php'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [EnsureValidLicense::class]);
        $middleware->web(append: [EnsureUserIsActive::class, \App\Http\Middleware\CanonicalResourceUrls::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('webhooks/*') || $request->expectsJson(),
        );
        $exceptions->dontReport(ProviderException::class);
        $exceptions->render(fn (ProviderException $exception) => response()->json([
            'message' => $exception->getMessage(),
            'category' => $exception->category->value,
        ], 502));
    })->create();
