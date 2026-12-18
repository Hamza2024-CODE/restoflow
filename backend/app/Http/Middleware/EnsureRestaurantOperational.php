<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRestaurantOperational
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $restaurant = $this->tenantContext->restaurant();

        if (! $restaurant || ! $restaurant->isOperational()) {
            return response()->json([
                'message' => 'Restaurant account is pending approval or suspended.',
                'restaurant_status' => $restaurant?->status?->value,
            ], 403);
        }

        return $next($request);
    }
}
