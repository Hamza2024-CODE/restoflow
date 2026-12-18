<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\AdvancedAnalyticsService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RestaurantAnalyticsController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AdvancedAnalyticsService $analytics,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();
        $user = $request->user();

        if (! $restaurant || (! $user->hasRestaurantPermission($restaurant, 'reports.view') && ! $user->hasRestaurantPermission($restaurant, 'pos.reports.view'))) {
            return response()->json(['message' => 'Forbidden: Missing analytics reporting permission.'], 403);
        }

        $range = (string) $request->query('range', '30d');
        if (! in_array($range, ['today', '1d', '7d', '30d', '90d'], true)) {
            $range = '30d';
        }

        return response()->json([
            'data' => $this->analytics->summary($restaurant, $range),
        ]);
    }
}
