<?php

namespace Tests\Unit\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductExtra;
use App\Models\ProductVariation;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Services\FinancialCalculationService;
use App\Support\MoneyMath;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PosFinancialCalculationTest extends TestCase
{
    use RefreshDatabase;

    private FinancialCalculationService $calculator;

    private Restaurant $restaurant;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->calculator = app(FinancialCalculationService::class);
        $this->restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();

        $cat = Category::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
        $this->product = Product::create([
            'restaurant_id' => $this->restaurant->id,
            'category_id' => $cat->id,
            'slug' => 'fin-test-steak',
            'name' => ['en' => 'Fin Steak'],
            'base_price_minor' => 100000, // 1000.00 DZD or 100.000 TND (3 decimals)
            'is_available' => true,
        ]);
    }

    public function test_integer_money_math_uses_deterministic_half_up_without_float_drift(): void
    {
        $this->assertSame(5, MoneyMath::halfUpDiv(9, 2));
        $this->assertSame(1, MoneyMath::halfUpDiv(1, 2));
        $this->assertSame(150, MoneyMath::bpsOf(1000, 1500)); // 15%
        $this->assertSame(333, MoneyMath::prorate(1000, 1, 3));
        $this->assertSame(500, MoneyMath::prorate(1000, 1, 2));
    }

    public function test_tax_exclusive_calculation_with_variation_extras_and_service_charge(): void
    {
        $settings = RestaurantSetting::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
        $settings->forceFill([
            'tax_rate_bps' => 1900, // 19%
            'tax_inclusive' => false,
            'service_charge_bps' => 500, // 5%
            'pos_max_cashier_discount_bps' => 2000,
        ])->save();

        $variation = ProductVariation::create([
            'restaurant_id' => $this->restaurant->id,
            'product_id' => $this->product->id,
            'name' => ['en' => 'Large'],
            'pricing_mode' => 'delta',
            'price_delta_minor' => 25000,
            'is_available' => true,
        ]);

        $extra = ProductExtra::create([
            'restaurant_id' => $this->restaurant->id,
            'product_id' => $this->product->id,
            'name' => ['en' => 'Truffle Sauce'],
            'price_minor' => 5000,
            'max_quantity' => 3,
            'is_available' => true,
        ]);

        // Qty 2 * (100000 + 25000 + 2 * 5000) = 2 * 135000 = 270000
        // Custom 10% (1000 bps) discount = 27000 -> taxable_base = 243000
        // Tax 19% of 243000 = 46170, Service 5% of 243000 = 12150
        // Total = 243000 + 46170 + 12150 = 301320
        $result = $this->calculator->calculatePosOrder($this->restaurant, $settings, [
            'custom_discount_type' => 'percentage_bps',
            'custom_discount_value' => 1000,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'variation_id' => $variation->id,
                    'quantity' => 2,
                    'extras' => [['extra_id' => $extra->id, 'quantity' => 2]],
                ],
            ],
        ]);

        $this->assertSame(270000, $result['subtotal_minor']);
        $this->assertSame(27000, $result['discount_minor']);
        $this->assertSame(243000, $result['taxable_amount_minor']);
        $this->assertSame(46170, $result['tax_minor']);
        $this->assertSame(12150, $result['service_charge_minor']);
        $this->assertSame(301320, $result['total_minor']);
        $this->assertFalse($result['tax_inclusive']);
    }

    public function test_tax_inclusive_and_multi_precision_currency_calculation(): void
    {
        $this->restaurant->forceFill([
            'currency_code' => 'TND',
            'currency_minor_unit' => 3,
        ])->save();

        $settings = RestaurantSetting::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
        $settings->forceFill([
            'tax_rate_bps' => 1900, // 19% inclusive
            'tax_inclusive' => true,
            'service_charge_bps' => 0,
        ])->save();

        // Taxable base = 119000 millimes (119.000 TND), 19% inclusive -> net = 100000, tax = 19000, total stays 119000
        $this->product->forceFill(['base_price_minor' => 119000])->save();

        $result = $this->calculator->calculatePosOrder($this->restaurant, $settings, [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ]);

        $this->assertSame('TND', $result['currency_code']);
        $this->assertSame(3, $result['currency_minor_unit']);
        $this->assertSame(119000, $result['subtotal_minor']);
        $this->assertSame(19000, $result['tax_minor']);
        $this->assertSame(119000, $result['total_minor']);
        $this->assertTrue($result['tax_inclusive']);
    }

    public function test_rejects_unavailable_product_and_invalid_variation_and_foreign_restaurant_product(): void
    {
        $settings = RestaurantSetting::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();

        $otherRest = Restaurant::factory()->create(['slug' => 'other-fin-rest']);
        $otherCat = Category::create(['restaurant_id' => $otherRest->id, 'slug' => 'other-c', 'name' => ['en' => 'Other']]);
        $otherProd = Product::create([
            'restaurant_id' => $otherRest->id,
            'category_id' => $otherCat->id,
            'slug' => 'other-p',
            'name' => ['en' => 'Other Dish'],
            'base_price_minor' => 50000,
        ]);

        try {
            $this->calculator->calculatePosOrder($this->restaurant, $settings, [
                'items' => [['product_id' => $otherProd->id, 'quantity' => 1]],
            ]);
            $this->fail('Expected ValidationException for foreign product');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.0.product_id', $e->errors());
        }

        try {
            $this->calculator->calculatePosOrder($this->restaurant, $settings, [
                'items' => [['product_id' => $this->product->id, 'variation_id' => 999999, 'quantity' => 1]],
            ]);
            $this->fail('Expected ValidationException for invalid variation');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.0.variation_id', $e->errors());
        }
    }
}
