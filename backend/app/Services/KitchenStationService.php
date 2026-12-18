<?php

namespace App\Services;

use App\Models\Category;
use App\Models\KitchenStation;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KitchenStationService
{
    public function __construct(
        private readonly SecurityAuditService $audit,
    ) {}

    public function ensureDefaultStation(Restaurant $restaurant): KitchenStation
    {
        $existing = KitchenStation::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->whereNull('deleted_at')
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->first();

        if ($existing) {
            return $existing;
        }

        // Handle rare edge where GENERAL was previously soft-deleted
        $trashedGeneral = KitchenStation::withTrashed()
            ->where('restaurant_id', $restaurant->id)
            ->where('code', 'GENERAL')
            ->whereNotNull('deleted_at')
            ->first();
        if ($trashedGeneral) {
            $trashedGeneral->restore();
            $trashedGeneral->forceFill(['is_default' => true, 'is_active' => true])->save();

            return $trashedGeneral;
        }

        return KitchenStation::create([
            'restaurant_id' => $restaurant->id,
            'code' => 'GENERAL',
            'name' => ['en' => 'General Kitchen', 'fr' => 'Cuisine Generale', 'ar' => 'المطبخ العام'],
            'color' => '#3B82F6',
            'icon' => 'Utensils',
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    /**
     * @return Collection<int, KitchenStation>
     */
    public function list(Restaurant $restaurant): Collection
    {
        $this->ensureDefaultStation($restaurant);

        return KitchenStation::query()
            ->where('restaurant_id', $restaurant->id)
            ->withCount(['categories', 'products'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function create(Restaurant $restaurant, array $data, User $actor, Request $request): KitchenStation
    {
        $code = mb_strtoupper(trim((string) $data['code']));
        if (KitchenStation::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('code', $code)
            ->whereNull('deleted_at')
            ->exists()) {
            throw ValidationException::withMessages([
                'code' => ["Kitchen station code [{$code}] already exists in this restaurant."],
            ]);
        }

        return DB::transaction(function () use ($restaurant, $data, $code, $actor, $request) {
            $trashed = KitchenStation::withTrashed()
                ->where('restaurant_id', $restaurant->id)
                ->where('code', $code)
                ->whereNotNull('deleted_at')
                ->first();
            if ($trashed) {
                $trashed->forceFill(['code' => $code.'-DEL-'.$trashed->id])->save();
            }

            if (! empty($data['is_default'])) {
                KitchenStation::withoutGlobalScopes()
                    ->where('restaurant_id', $restaurant->id)
                    ->update(['is_default' => false]);
            }

            $station = KitchenStation::create([
                'restaurant_id' => $restaurant->id,
                'code' => $code,
                'name' => $data['name'],
                'color' => $data['color'] ?? '#3B82F6',
                'icon' => $data['icon'] ?? 'Flame',
                'is_default' => (bool) ($data['is_default'] ?? false),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'sort_order' => (int) ($data['sort_order'] ?? ((KitchenStation::query()->where('restaurant_id', $restaurant->id)->max('sort_order') ?? 0) + 1)),
            ]);

            $this->audit->recordAudit(
                'kitchen.station_created',
                'restaurant_user',
                $actor,
                $restaurant->id,
                KitchenStation::class,
                $station->id,
                null,
                ['code' => $station->code, 'is_default' => $station->is_default],
                $request
            );

            return $station->loadCount(['categories', 'products']);
        });
    }

    public function update(KitchenStation $station, array $data, User $actor, Request $request): KitchenStation
    {
        $old = $station->only(['code', 'name', 'color', 'icon', 'is_default', 'is_active', 'sort_order']);

        if (isset($data['code'])) {
            $code = mb_strtoupper(trim((string) $data['code']));
            $exists = KitchenStation::withoutGlobalScopes()
                ->where('restaurant_id', $station->restaurant_id)
                ->where('id', '!=', $station->id)
                ->where('code', $code)
                ->whereNull('deleted_at')
                ->exists();
            if ($exists) {
                throw ValidationException::withMessages([
                    'code' => ["Kitchen station code [{$code}] is already assigned."],
                ]);
            }
            $data['code'] = $code;
        }

        return DB::transaction(function () use ($station, $data, $old, $actor, $request) {
            if (! empty($data['is_default'])) {
                KitchenStation::withoutGlobalScopes()
                    ->where('restaurant_id', $station->restaurant_id)
                    ->where('id', '!=', $station->id)
                    ->update(['is_default' => false]);
            } elseif (array_key_exists('is_default', $data) && ! $data['is_default'] && $station->is_default) {
                throw ValidationException::withMessages([
                    'is_default' => ['Another kitchen station must be marked default before unsetting this fallback station.'],
                ]);
            }

            if (array_key_exists('is_active', $data) && ! $data['is_active'] && $station->is_default) {
                throw ValidationException::withMessages([
                    'is_active' => ['The default fallback kitchen station cannot be deactivated while designated as fallback.'],
                ]);
            }

            $station->update($data);

            $this->audit->recordAudit(
                'kitchen.station_updated',
                'restaurant_user',
                $actor,
                $station->restaurant_id,
                KitchenStation::class,
                $station->id,
                $old,
                $station->only(['code', 'name', 'color', 'icon', 'is_default', 'is_active', 'sort_order']),
                $request
            );

            return $station->fresh()->loadCount(['categories', 'products']);
        });
    }

    public function delete(KitchenStation $station, User $actor, Request $request): void
    {
        if ($station->is_default) {
            throw ValidationException::withMessages([
                'station' => ['Cannot delete the default fallback kitchen station.'],
            ]);
        }

        $activeCount = KitchenStation::withoutGlobalScopes()
            ->where('restaurant_id', $station->restaurant_id)
            ->whereNull('deleted_at')
            ->count();

        if ($activeCount <= 1) {
            throw ValidationException::withMessages([
                'station' => ['At least one kitchen station must remain active for this restaurant.'],
            ]);
        }

        DB::transaction(function () use ($station, $actor, $request) {
            Category::withoutGlobalScopes()
                ->where('restaurant_id', $station->restaurant_id)
                ->where('kitchen_station_id', $station->id)
                ->update(['kitchen_station_id' => null]);

            Product::withoutGlobalScopes()
                ->where('restaurant_id', $station->restaurant_id)
                ->where('kitchen_station_id', $station->id)
                ->update(['kitchen_station_id' => null]);

            $station->delete();

            $this->audit->recordAudit(
                'kitchen.station_deleted',
                'restaurant_user',
                $actor,
                $station->restaurant_id,
                KitchenStation::class,
                $station->id,
                ['code' => $station->code],
                null,
                $request
            );
        });
    }

    /**
     * Atomically assigns categories and products to a station, deduplicating IDs and preventing
     * cross-tenant assignments or accidental duplicate mappings.
     *
     * @param  array<int, int>  $categoryIds
     * @param  array<int, int>  $productIds
     */
    public function syncAssignments(
        KitchenStation $station,
        array $categoryIds,
        array $productIds,
        User $actor,
        Request $request
    ): KitchenStation {
        $uniqueCatIds = array_values(array_unique(array_map('intval', $categoryIds)));
        $uniqueProdIds = array_values(array_unique(array_map('intval', $productIds)));

        if ($uniqueCatIds !== []) {
            $ownedCatCount = Category::withoutGlobalScopes()
                ->where('restaurant_id', $station->restaurant_id)
                ->whereNull('deleted_at')
                ->whereIn('id', $uniqueCatIds)
                ->count();
            if ($ownedCatCount !== count($uniqueCatIds)) {
                throw ValidationException::withMessages([
                    'category_ids' => ['One or more selected categories do not belong to this restaurant.'],
                ]);
            }
        }

        if ($uniqueProdIds !== []) {
            $ownedProdCount = Product::withoutGlobalScopes()
                ->where('restaurant_id', $station->restaurant_id)
                ->whereNull('deleted_at')
                ->whereIn('id', $uniqueProdIds)
                ->count();
            if ($ownedProdCount !== count($uniqueProdIds)) {
                throw ValidationException::withMessages([
                    'product_ids' => ['One or more selected products do not belong to this restaurant.'],
                ]);
            }
        }

        DB::transaction(function () use ($station, $uniqueCatIds, $uniqueProdIds, $actor, $request) {
            Category::withoutGlobalScopes()
                ->where('restaurant_id', $station->restaurant_id)
                ->where('kitchen_station_id', $station->id)
                ->when($uniqueCatIds !== [], fn ($q) => $q->whereNotIn('id', $uniqueCatIds))
                ->update(['kitchen_station_id' => null]);

            if ($uniqueCatIds !== []) {
                Category::withoutGlobalScopes()
                    ->where('restaurant_id', $station->restaurant_id)
                    ->whereIn('id', $uniqueCatIds)
                    ->update(['kitchen_station_id' => $station->id]);
            }

            Product::withoutGlobalScopes()
                ->where('restaurant_id', $station->restaurant_id)
                ->where('kitchen_station_id', $station->id)
                ->when($uniqueProdIds !== [], fn ($q) => $q->whereNotIn('id', $uniqueProdIds))
                ->update(['kitchen_station_id' => null]);

            if ($uniqueProdIds !== []) {
                Product::withoutGlobalScopes()
                    ->where('restaurant_id', $station->restaurant_id)
                    ->whereIn('id', $uniqueProdIds)
                    ->update(['kitchen_station_id' => $station->id]);
            }

            $this->audit->recordAudit(
                'kitchen.station_assignments_updated',
                'restaurant_user',
                $actor,
                $station->restaurant_id,
                KitchenStation::class,
                $station->id,
                null,
                ['category_ids' => $uniqueCatIds, 'product_ids' => $uniqueProdIds],
                $request
            );
        });

        return $station->fresh()->load(['categories:id,name', 'products:id,name'])->loadCount(['categories', 'products']);
    }

    /**
     * Resolves the authoritative kitchen station ID & name snapshot for a product at checkout.
     *
     * @return array{station_id: int|null, station_name: array<string, string>|null}
     */
    public function resolveForProduct(Restaurant $restaurant, Product $product): array
    {
        $stationId = $product->kitchen_station_id ?: $product->category?->kitchen_station_id;
        $station = null;

        if ($stationId) {
            $station = KitchenStation::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereNull('deleted_at')
                ->where('is_active', true)
                ->find($stationId);
        }

        if (! $station) {
            $station = KitchenStation::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereNull('deleted_at')
                ->where('is_active', true)
                ->where('is_default', true)
                ->first();
        }

        return [
            'station_id' => $station?->id,
            'station_name' => $station?->name,
        ];
    }
}
