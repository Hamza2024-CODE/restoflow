<?php

namespace App\Services;

use App\Models\QrCode;
use App\Models\Restaurant;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TableManagementService
{
    public function __construct(
        private readonly PlanQuotaService $quotas,
        private readonly SecurityAuditService $audit,
    ) {}

    public function create(Restaurant $restaurant, array $data, User $actor, Request $request): RestaurantTable
    {
        $this->quotas->assertCanAddTable($restaurant);

        $code = mb_strtoupper(trim((string) $data['code']));
        if (RestaurantTable::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('code', $code)
            ->whereNull('deleted_at')
            ->exists()) {
            throw ValidationException::withMessages(['code' => ["Table code [{$code}] already exists in this restaurant."]]);
        }

        return DB::transaction(function () use ($restaurant, $data, $code, $actor, $request) {
            // Reclaim soft-deleted code slot cleanly if reusing a previously removed table code
            $trashed = RestaurantTable::withTrashed()
                ->where('restaurant_id', $restaurant->id)
                ->where('code', $code)
                ->whereNotNull('deleted_at')
                ->first();
            if ($trashed) {
                $trashed->forceFill(['code' => $code.'-OLD-'.$trashed->id])->save();
            }

            $table = RestaurantTable::create([
                'restaurant_id' => $restaurant->id,
                'code' => $code,
                'name' => $data['name'],
                'zone' => isset($data['zone']) ? trim((string) $data['zone']) : null,
                'capacity' => (int) ($data['capacity'] ?? 4),
                'status' => $data['status'] ?? 'available',
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'sort_order' => (int) ($data['sort_order'] ?? ((RestaurantTable::query()->max('sort_order') ?? 0) + 1)),
            ]);

            $this->audit->recordAudit(
                'table.created',
                'restaurant_user',
                $actor,
                $restaurant->id,
                RestaurantTable::class,
                $table->id,
                null,
                ['code' => $table->code, 'zone' => $table->zone, 'capacity' => $table->capacity],
                $request
            );

            return $table;
        });
    }

    public function update(RestaurantTable $table, array $data, User $actor, Request $request): RestaurantTable
    {
        $old = ['code' => $table->code, 'zone' => $table->zone, 'capacity' => $table->capacity, 'status' => $table->status, 'is_active' => $table->is_active];

        if (isset($data['code'])) {
            $code = mb_strtoupper(trim((string) $data['code']));
            $exists = RestaurantTable::withoutGlobalScopes()
                ->where('restaurant_id', $table->restaurant_id)
                ->where('id', '!=', $table->id)
                ->where('code', $code)
                ->whereNull('deleted_at')
                ->exists();
            if ($exists) {
                throw ValidationException::withMessages(['code' => ["Table code [{$code}] is already assigned to another table."]]);
            }
            $data['code'] = $code;
        }

        if (isset($data['zone'])) {
            $data['zone'] = trim((string) $data['zone']) ?: null;
        }

        $table->update($data);

        $this->audit->recordAudit(
            'table.updated',
            'restaurant_user',
            $actor,
            $table->restaurant_id,
            RestaurantTable::class,
            $table->id,
            $old,
            $table->only(['code', 'zone', 'capacity', 'status', 'is_active']),
            $request
        );

        return $table->fresh();
    }

    public function delete(RestaurantTable $table, User $actor, Request $request): void
    {
        DB::transaction(function () use ($table, $actor, $request) {
            QrCode::withoutGlobalScopes()
                ->where('restaurant_id', $table->restaurant_id)
                ->where('table_id', $table->id)
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'revoked_at' => now(),
                ]);

            $table->delete();

            $this->audit->recordAudit(
                'table.deleted',
                'restaurant_user',
                $actor,
                $table->restaurant_id,
                RestaurantTable::class,
                $table->id,
                ['code' => $table->code],
                null,
                $request
            );
        });
    }
}
