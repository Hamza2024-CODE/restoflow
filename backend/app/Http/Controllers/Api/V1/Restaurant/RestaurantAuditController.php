<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RestaurantAuditController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        $restaurantId = $this->tenantContext->restaurantId();
        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        $query = AuditLog::query()
            ->where('restaurant_id', $restaurantId)
            ->with('actor:id,name,email')
            ->latest('id');

        if ($action = $request->query('action')) {
            $query->where('action', 'like', "%{$action}%");
        }

        return response()->json($query->paginate($perPage));
    }
}
