<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('phone', 32);
            $table->string('email', 191)->nullable();
            $table->string('preferred_locale', 10)->nullable();
            $table->unsignedInteger('orders_count')->default(0);
            $table->unsignedBigInteger('total_spent_minor')->default(0);
            $table->timestamp('last_order_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['restaurant_id', 'phone'], 'customers_tenant_phone_unique');
            $table->index(['restaurant_id', 'last_order_at'], 'customers_tenant_last_order_idx');
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('table_id')->nullable()->constrained('restaurant_tables')->nullOnDelete();
            $table->foreignId('qr_code_id')->nullable()->constrained('qr_codes')->nullOnDelete();
            $table->foreignId('discount_id')->nullable()->constrained('discounts')->nullOnDelete();
            $table->string('order_number', 40);
            $table->char('tracking_token', 64)->unique();
            $table->string('order_type', 24); // dine_in | takeaway | pickup
            $table->string('status', 24)->default('pending'); // pending | accepted | preparing | ready | completed | rejected | cancelled
            $table->string('priority', 20)->default('normal'); // normal | high | urgent
            $table->string('customer_name', 160);
            $table->string('customer_phone', 32)->nullable();
            $table->string('table_label_snapshot', 64)->nullable();
            $table->char('currency_code', 3)->default('DZD');
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('service_charge_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->string('payment_method', 32)->default('cash'); // cash | online
            $table->string('payment_status', 32)->default('unpaid');
            $table->text('customer_notes')->nullable();
            $table->text('kitchen_notes')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->unsignedSmallInteger('estimated_prep_minutes')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('preparing_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('locale', 10)->default('en');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['restaurant_id', 'order_number'], 'orders_tenant_number_unique');
            $table->index(['restaurant_id', 'status', 'created_at'], 'orders_kds_board_idx');
            $table->index(['restaurant_id', 'created_at'], 'orders_tenant_created_idx');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('product_variation_id')->nullable()->constrained('product_variations')->nullOnDelete();
            $table->json('product_name_snapshot');
            $table->json('variation_name_snapshot')->nullable();
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedBigInteger('extras_unit_minor')->default(0);
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('line_total_minor');
            $table->json('extras_snapshot')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['restaurant_id', 'order_id'], 'order_items_tenant_order_idx');
        });

        Schema::create('order_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_type', 24)->default('staff'); // system | customer | staff | kds | api
            $table->string('note', 500)->nullable();
            $table->timestamp('changed_at');

            $table->index(['restaurant_id', 'order_id', 'changed_at'], 'order_status_history_lookup_idx');
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->string('invoice_number', 40);
            $table->timestamp('issued_at');
            $table->char('currency_code', 3)->default('DZD');
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('service_charge_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->string('payment_method', 32);
            $table->string('payment_status', 32);
            $table->string('locale', 10)->default('en');
            $table->json('restaurant_snapshot');
            $table->json('customer_snapshot');
            $table->json('tax_breakdown')->nullable();
            $table->string('pdf_path', 500)->nullable();
            $table->timestamps();

            $table->unique(['restaurant_id', 'invoice_number'], 'invoices_tenant_number_unique');
            $table->index(['restaurant_id', 'issued_at'], 'invoices_tenant_issued_idx');
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->json('product_name');
            $table->json('variation_name')->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price_minor');
            $table->json('extras_snapshot')->nullable();
            $table->unsignedBigInteger('line_total_minor');
            $table->timestamps();

            $table->index(['restaurant_id', 'invoice_id'], 'invoice_items_tenant_invoice_idx');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->string('provider', 64);
            $table->string('method', 32); // cash | online
            $table->string('status', 32)->default('pending');
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('refunded_minor')->default(0);
            $table->char('currency_code', 3)->default('DZD');
            $table->char('idempotency_key', 64)->unique();
            $table->string('provider_reference', 160)->nullable();
            $table->string('checkout_url', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_reason', 500)->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['restaurant_id', 'status', 'created_at'], 'payments_tenant_status_idx');
            $table->index('provider_reference', 'payments_provider_ref_idx');
            $table->index('order_id', 'payments_order_idx');
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->nullable()->constrained('restaurants')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('subscription_payment_id')->nullable()->constrained('subscription_payments')->nullOnDelete();
            $table->string('provider', 64);
            $table->string('event_type', 40); // checkout_init | verify | webhook | refund | reconcile
            $table->string('external_event_id', 128)->nullable();
            $table->boolean('signature_valid')->nullable();
            $table->string('status', 32)->default('received'); // received | processed | ignored | failed
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->json('payload_sanitized');
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['provider', 'external_event_id'], 'payment_tx_provider_event_idx');
            $table->index(['payment_id', 'event_type'], 'payment_tx_payment_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('order_status_history');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
    }
};
