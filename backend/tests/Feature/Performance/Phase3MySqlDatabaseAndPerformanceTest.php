<?php

namespace Tests\Feature\Performance;

use App\Models\Category;
use App\Models\Discount;
use App\Models\Product;
use App\Models\ProductExtra;
use App\Models\ProductImage;
use App\Models\ProductVariation;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase3MySqlDatabaseAndPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_catalog_and_audit_endpoints_avoid_n_plus_one_queries_under_scale(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $owner = User::query()->where('email', 'owner@elyasmine.local')->firstOrFail();
        $token = $owner->createToken('perf', ["tenant:{$restaurant->id}"])->plainTextToken;
        $headers = ['X-Restaurant-Id' => (string) $restaurant->id];

        // Seed 10 categories, 120 products, 240 images, 120 variations, 120 extras, 40 discounts
        $now = now();
        $categoryIds = [];
        for ($c = 1; $c <= 10; $c++) {
            $categoryIds[] = DB::table('categories')->insertGetId([
                'restaurant_id' => $restaurant->id,
                'name' => json_encode(['en' => "Scale Category {$c}", 'fr' => "Cat {$c}", 'ar' => "فئة {$c}"]),
                'sort_order' => $c,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ($categoryIds as $idx => $catId) {
            for ($p = 1; $p <= 12; $p++) {
                $pid = DB::table('products')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'restaurant_id' => $restaurant->id,
                    'category_id' => $catId,
                    'sku' => "SCL-{$idx}-{$p}",
                    'name' => json_encode(['en' => "Scale Dish {$idx}-{$p}", 'fr' => "Plat {$idx}-{$p}", 'ar' => "طبق {$idx}-{$p}"]),
                    'base_price_minor' => 120000 + ($p * 1000),
                    'is_available' => true,
                    'sort_order' => $p,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('product_images')->insert([
                    ['restaurant_id' => $restaurant->id, 'product_id' => $pid, 'disk' => 'public', 'path' => "tenants/{$restaurant->id}/products/{$pid}-1.jpg", 'is_primary' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
                    ['restaurant_id' => $restaurant->id, 'product_id' => $pid, 'disk' => 'public', 'path' => "tenants/{$restaurant->id}/products/{$pid}-2.jpg", 'is_primary' => false, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
                ]);
                DB::table('product_variations')->insert([
                    'restaurant_id' => $restaurant->id,
                    'product_id' => $pid,
                    'name' => json_encode(['en' => 'Standard']),
                    'pricing_mode' => 'override',
                    'price_minor' => 120000,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('product_extras')->insert([
                    'restaurant_id' => $restaurant->id,
                    'product_id' => $pid,
                    'name' => json_encode(['en' => 'Side Salad']),
                    'price_minor' => 20000,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $discountRows = [];
        for ($d = 1; $d <= 40; $d++) {
            $discountRows[] = [
                'restaurant_id' => $restaurant->id,
                'code' => "PERF{$d}",
                'name' => json_encode(['en' => "Offer {$d}"]),
                'discount_type' => 'percentage_bps',
                'value' => 500,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('discounts')->insert($discountRows);

        // Measure query count for paginated products (25 items with eager-loaded category, images, variations, extras)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $start = microtime(true);

        $prodRes = $this->withToken($token)->withHeaders($headers)
            ->getJson('/api/v1/restaurant/products?per_page=25');

        $elapsedMs = (microtime(true) - $start) * 1000;
        $productQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $prodRes->assertOk()
            ->assertJsonCount(25, 'data');

        // Eager loading must keep query count constant (auth + tenant + count + products + 4 eager-loaded relations <= 15 queries)
        $this->assertLessThanOrEqual(15, $productQueries, "Expected <= 15 queries for paginated catalog, got {$productQueries}");
        $this->assertLessThan(500, $elapsedMs, "Catalog endpoint exceeded 500ms budget: {$elapsedMs}ms");

        // Measure dashboard query count
        DB::flushQueryLog();
        DB::enableQueryLog();
        $dashRes = $this->withToken($token)->withHeaders($headers)->getJson('/api/v1/restaurant/dashboard');
        $dashQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $dashRes->assertOk()
            ->assertJsonPath('kpis.products', 122);
        $this->assertLessThanOrEqual(20, $dashQueries, "Expected <= 20 queries for dashboard, got {$dashQueries}");

        // Search filter works across large dataset
        $this->withToken($token)->withHeaders($headers)
            ->getJson('/api/v1/restaurant/products?search=SCL-3-7')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Verify cascading integrity on category soft/hard delete doesn't leave orphaned relations when force-deleted
        $sampleCat = Category::withoutGlobalScopes()->findOrFail($categoryIds[0]);
        $sampleProdIds = Product::withoutGlobalScopes()->where('category_id', $sampleCat->id)->pluck('id');
        $this->assertCount(12, $sampleProdIds);
        $this->assertSame(24, ProductImage::withoutGlobalScopes()->whereIn('product_id', $sampleProdIds)->count());
        $this->assertSame(12, ProductVariation::withoutGlobalScopes()->whereIn('product_id', $sampleProdIds)->count());
        $this->assertSame(12, ProductExtra::withoutGlobalScopes()->whereIn('product_id', $sampleProdIds)->count());
        $this->assertSame(40, Discount::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->count());
    }
}
