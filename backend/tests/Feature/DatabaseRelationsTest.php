<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Enums\QrType;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductExtra;
use App\Models\ProductVariation;
use App\Models\QrCode;
use App\Models\Restaurant;
use App\Models\RestaurantTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DatabaseRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_relational_graph_persists_with_foreign_keys_and_snapshots(): void
    {
        $restaurant = Restaurant::factory()->create();
        $menu = Menu::factory()->create(['restaurant_id' => $restaurant->id]);
        $category = Category::factory()->create(['restaurant_id' => $restaurant->id, 'menu_id' => $menu->id]);
        $product = Product::factory()->create(['restaurant_id' => $restaurant->id, 'category_id' => $category->id, 'base_price_minor' => 120000]);

        $variation = ProductVariation::create([
            'restaurant_id' => $restaurant->id,
            'product_id' => $product->id,
            'name' => ['en' => 'Large'],
            'pricing_mode' => 'override',
            'price_minor' => 150000,
        ]);

        $extra = ProductExtra::create([
            'restaurant_id' => $restaurant->id,
            'product_id' => $product->id,
            'name' => ['en' => 'Extra Cheese'],
            'price_minor' => 20000,
        ]);

        $table = RestaurantTable::create([
            'restaurant_id' => $restaurant->id,
            'code' => 'T01',
            'name' => ['en' => 'Table 1'],
            'capacity' => 4,
        ]);

        $qr = QrCode::create([
            'restaurant_id' => $restaurant->id,
            'table_id' => $table->id,
            'menu_id' => $menu->id,
            'qr_type' => QrType::TABLE,
            'label' => 'Table 1 QR',
            'token' => hash('sha256', Str::random(32)),
            'target_path' => '/q/t01',
        ]);

        $customer = Customer::create([
            'restaurant_id' => $restaurant->id,
            'name' => 'Sami',
            'phone' => '+213550998877',
        ]);

        $order = Order::create([
            'restaurant_id' => $restaurant->id,
            'customer_id' => $customer->id,
            'table_id' => $table->id,
            'qr_code_id' => $qr->id,
            'order_number' => 'ORD-2026-0001',
            'tracking_token' => hash('sha256', Str::random(32)),
            'order_type' => OrderType::DINE_IN,
            'status' => OrderStatus::PENDING,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'currency_code' => 'DZD',
            'subtotal_minor' => 170000,
            'total_minor' => 170000,
            'payment_method' => 'cash',
            'payment_status' => PaymentStatus::UNPAID,
        ]);

        OrderItem::create([
            'restaurant_id' => $restaurant->id,
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variation_id' => $variation->id,
            'product_name_snapshot' => $product->name,
            'variation_name_snapshot' => $variation->name,
            'unit_price_minor' => 150000,
            'extras_unit_minor' => 20000,
            'quantity' => 1,
            'line_total_minor' => 170000,
            'extras_snapshot' => [['id' => $extra->id, 'name' => $extra->name, 'price_minor' => 20000]],
        ]);

        OrderStatusHistory::create([
            'restaurant_id' => $restaurant->id,
            'order_id' => $order->id,
            'from_status' => null,
            'to_status' => OrderStatus::PENDING->value,
            'actor_type' => 'customer',
            'changed_at' => now(),
        ]);

        $invoice = Invoice::create([
            'restaurant_id' => $restaurant->id,
            'order_id' => $order->id,
            'invoice_number' => 'INV-2026-0001',
            'issued_at' => now(),
            'currency_code' => 'DZD',
            'subtotal_minor' => 170000,
            'total_minor' => 170000,
            'payment_method' => 'cash',
            'payment_status' => 'unpaid',
            'restaurant_snapshot' => ['name' => $restaurant->name],
            'customer_snapshot' => ['name' => $customer->name, 'phone' => $customer->phone],
        ]);

        InvoiceItem::create([
            'restaurant_id' => $restaurant->id,
            'invoice_id' => $invoice->id,
            'product_name' => $product->name,
            'quantity' => 1,
            'unit_price_minor' => 170000,
            'line_total_minor' => 170000,
        ]);

        Payment::create([
            'restaurant_id' => $restaurant->id,
            'order_id' => $order->id,
            'invoice_id' => $invoice->id,
            'provider' => 'cash',
            'method' => 'cash',
            'status' => PaymentStatus::PENDING,
            'amount_minor' => 170000,
            'currency_code' => 'DZD',
            'idempotency_key' => hash('sha256', Str::random(24)),
        ]);

        $this->assertCount(1, $restaurant->menus);
        $this->assertCount(1, $product->variations);
        $this->assertCount(1, $product->extras);
        $this->assertCount(1, $order->items);
        $this->assertCount(1, $order->statusHistory);
        $this->assertEquals('INV-2026-0001', $order->invoice->invoice_number);
        $this->assertCount(1, $order->payments);
    }
}
