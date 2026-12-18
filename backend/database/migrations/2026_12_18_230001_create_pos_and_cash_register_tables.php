<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_registers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('code', 40);
            $table->json('name');
            $table->string('location', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('requires_shift')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['restaurant_id', 'code'], 'cash_registers_tenant_code_unique');
            $table->index(['restaurant_id', 'is_active'], 'cash_registers_active_idx');
        });

        Schema::create('cash_register_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('cash_register_id')->constrained('cash_registers')->cascadeOnDelete();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('open'); // open | closed | reconciled
            $table->char('currency_code', 3)->default('DZD');
            $table->unsignedBigInteger('opening_balance_minor')->default(0);
            $table->unsignedBigInteger('expected_cash_minor')->default(0);
            $table->unsignedBigInteger('actual_cash_minor')->nullable();
            $table->bigInteger('cash_difference_minor')->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->string('closing_note', 500)->nullable();
            $table->json('closing_snapshot')->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->timestamps();

            $table->unique(['restaurant_id', 'idempotency_key'], 'crs_tenant_idem_unique');
            $table->index(['restaurant_id', 'cash_register_id', 'status'], 'crs_register_status_idx');
            $table->index(['restaurant_id', 'opened_by', 'status'], 'crs_cashier_status_idx');
        });

        Schema::create('pos_refunds', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('cash_register_session_id')->nullable()->constrained('cash_register_sessions')->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('refund_number', 40);
            $table->string('status', 24)->default('pending_approval'); // pending_approval | completed | rejected
            $table->string('refund_type', 24)->default('partial'); // full | partial | item
            $table->string('payment_method', 32); // cash | manual_card | manual_other
            $table->char('currency_code', 3)->default('DZD');
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('tax_reversed_minor')->default(0);
            $table->unsignedBigInteger('service_reversed_minor')->default(0);
            $table->boolean('is_manual_settlement')->default(true);
            $table->string('reason', 500);
            $table->string('rejection_reason', 500)->nullable();
            $table->json('items_snapshot')->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['restaurant_id', 'refund_number'], 'pos_refunds_tenant_num_unique');
            $table->unique(['restaurant_id', 'idempotency_key'], 'pos_refunds_tenant_idem_unique');
            $table->index(['restaurant_id', 'order_id', 'status'], 'pos_refunds_order_status_idx');
        });

        Schema::create('cash_register_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('cash_register_id')->constrained('cash_registers')->cascadeOnDelete();
            $table->foreignId('cash_register_session_id')->constrained('cash_register_sessions')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained('pos_refunds')->nullOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 32); // opening | cash_in | cash_out | sale | refund | adjustment
            $table->string('payment_method', 32)->default('cash'); // cash | manual_card | manual_other
            $table->string('direction', 8); // in | out
            $table->boolean('affects_drawer')->default(true);
            $table->unsignedBigInteger('amount_minor');
            $table->bigInteger('balance_after_minor')->default(0);
            $table->char('currency_code', 3)->default('DZD');
            $table->string('reason', 300)->nullable();
            $table->string('reference', 120)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['restaurant_id', 'cash_register_session_id', 'type'], 'crt_session_type_idx');
            $table->index(['restaurant_id', 'order_id'], 'crt_order_idx');
        });

        Schema::create('pos_held_carts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('table_id')->nullable()->constrained('restaurant_tables')->nullOnDelete();
            $table->string('label', 120);
            $table->string('order_type', 24)->default('dine_in');
            $table->json('cart_payload');
            $table->timestamps();

            $table->index(['restaurant_id', 'cashier_id'], 'pos_held_carts_cashier_idx');
        });

        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->boolean('pos_require_open_register')->default(true)->after('cash_payment_enabled');
            $table->boolean('pos_allow_partial_payment')->default(false)->after('pos_require_open_register');
            $table->boolean('pos_allow_takeaway_anonymous')->default(true)->after('pos_allow_partial_payment');
            $table->boolean('pos_refund_requires_approval')->default(true)->after('pos_allow_takeaway_anonymous');
            $table->unsignedSmallInteger('pos_max_cashier_discount_bps')->default(1000)->after('pos_refund_requires_approval');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('source', 24)->default('qr')->after('order_type'); // qr | pos | api
            $table->foreignId('cashier_id')->nullable()->after('handled_by')->constrained('users')->nullOnDelete();
            $table->foreignId('cash_register_id')->nullable()->after('cashier_id')->constrained('cash_registers')->nullOnDelete();
            $table->foreignId('cash_register_session_id')->nullable()->after('cash_register_id')->constrained('cash_register_sessions')->nullOnDelete();
            $table->unsignedBigInteger('paid_minor')->default(0)->after('total_minor');
            $table->unsignedBigInteger('refunded_minor')->default(0)->after('paid_minor');
            $table->unsignedBigInteger('change_due_minor')->default(0)->after('refunded_minor');
            $table->boolean('tax_inclusive_snapshot')->default(false)->after('currency_code');
            $table->unsignedSmallInteger('tax_rate_bps_snapshot')->default(0)->after('tax_inclusive_snapshot');
            $table->unsignedSmallInteger('service_charge_bps_snapshot')->default(0)->after('tax_rate_bps_snapshot');
            $table->unsignedTinyInteger('currency_minor_unit_snapshot')->default(2)->after('currency_code');

            $table->index(['restaurant_id', 'source', 'created_at'], 'orders_pos_source_created_idx');
            $table->index(['restaurant_id', 'cashier_id', 'created_at'], 'orders_pos_cashier_idx');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('refunded_quantity')->default(0)->after('quantity');
            $table->unsignedBigInteger('refunded_minor')->default(0)->after('line_total_minor');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('cash_register_session_id')->nullable()->after('invoice_id')->constrained('cash_register_sessions')->nullOnDelete();
            $table->foreignId('cashier_id')->nullable()->after('cash_register_session_id')->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('received_minor')->nullable()->after('amount_minor');
            $table->unsignedBigInteger('change_due_minor')->default(0)->after('received_minor');
            $table->string('external_reference', 120)->nullable()->after('provider_reference');
            $table->string('notes', 300)->nullable()->after('failure_reason');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cashier_id');
            $table->dropConstrainedForeignId('cash_register_session_id');
            $table->dropColumn(['received_minor', 'change_due_minor', 'external_reference', 'notes']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['refunded_quantity', 'refunded_minor']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_pos_cashier_idx');
            $table->dropIndex('orders_pos_source_created_idx');
            $table->dropConstrainedForeignId('cash_register_session_id');
            $table->dropConstrainedForeignId('cash_register_id');
            $table->dropConstrainedForeignId('cashier_id');
            $table->dropColumn([
                'source',
                'paid_minor',
                'refunded_minor',
                'change_due_minor',
                'tax_inclusive_snapshot',
                'tax_rate_bps_snapshot',
                'service_charge_bps_snapshot',
                'currency_minor_unit_snapshot',
            ]);
        });

        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->dropColumn([
                'pos_require_open_register',
                'pos_allow_partial_payment',
                'pos_allow_takeaway_anonymous',
                'pos_refund_requires_approval',
                'pos_max_cashier_discount_bps',
            ]);
        });

        Schema::dropIfExists('pos_held_carts');
        Schema::dropIfExists('cash_register_transactions');
        Schema::dropIfExists('pos_refunds');
        Schema::dropIfExists('cash_register_sessions');
        Schema::dropIfExists('cash_registers');
    }
};
