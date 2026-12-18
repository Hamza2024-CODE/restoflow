<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\RestaurantTable;
use App\Services\PlanQuotaService;
use App\Services\TableManagementService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RestaurantTableController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TableManagementService $tables,
        private readonly PlanQuotaService $quotas,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', RestaurantTable::class);

        $restaurant = $this->tenantContext->restaurant();
        $perPage = max(1, min(100, (int) $request->integer('per_page', 50)));

        $query = RestaurantTable::query()
            ->withCount(['qrCodes as active_qr_count' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($zone = trim((string) $request->query('zone', ''))) {
            $query->where('zone', $zone);
        }
        if ($status = trim((string) $request->query('status', ''))) {
            $query->where('status', $status);
        }
        if ($request->has('is_active') && $request->query('is_active') !== '') {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where('code', 'like', '%'.$search.'%');
        }

        $zones = RestaurantTable::query()
            ->whereNotNull('zone')
            ->distinct()
            ->pluck('zone')
            ->values();

        return response()->json([
            ...$query->paginate($perPage)->toArray(),
            'zones' => $zones,
            'quotas' => [
                'limits' => $this->quotas->resolveLimits($restaurant),
                'usage' => $this->quotas->currentUsage($restaurant),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', RestaurantTable::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'min:1', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'min:1', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'zone' => ['nullable', 'string', 'max:64'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:30'],
            'status' => ['nullable', Rule::in(['available', 'occupied', 'reserved', 'disabled'])],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $table = $this->tables->create($this->tenantContext->restaurant(), $validated, $request->user(), $request);

        return response()->json(['message' => 'Table created.', 'data' => $table], 201);
    }

    public function update(RestaurantTable $table, Request $request): JsonResponse
    {
        Gate::authorize('update', $table);

        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'min:1', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['sometimes', 'array'],
            'name.en' => ['sometimes', 'string', 'min:1', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'zone' => ['nullable', 'string', 'max:64'],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'status' => ['sometimes', Rule::in(['available', 'occupied', 'reserved', 'disabled'])],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ]);

        $updated = $this->tables->update($table, $validated, $request->user(), $request);

        return response()->json(['message' => 'Table updated.', 'data' => $updated]);
    }

    public function destroy(RestaurantTable $table, Request $request): JsonResponse
    {
        Gate::authorize('delete', $table);

        $this->tables->delete($table, $request->user(), $request);

        return response()->json(['message' => 'Table deleted.']);
    }
}
