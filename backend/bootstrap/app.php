<?php

use App\Http\Middleware\EnsurePlatformDeveloper;
use App\Http\Middleware\EnsureRestaurantOperational;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\ResolveTenantContext;
use App\Http\Middleware\SetLocale;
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
        then: function (): void {
            Route::middleware(['api', SetLocale::class, 'throttle:api-v1'])
                ->prefix('api/v1')
                ->name('api.v1.')
                ->group(base_path('routes/api_v1.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'locale' => SetLocale::class,
            'developer' => EnsurePlatformDeveloper::class,
            'tenant' => ResolveTenantContext::class,
            'tenant.operational' => EnsureRestaurantOperational::class,
            'permission' => RequirePermission::class,
        ]);

        // Ensure tenant isolation context is resolved BEFORE route model binding (SubstituteBindings)
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenantContext::class);

        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }

            return '/login';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e) {
            return $request->is('api/*') || $request->expectsJson();
        });
    })->create();
