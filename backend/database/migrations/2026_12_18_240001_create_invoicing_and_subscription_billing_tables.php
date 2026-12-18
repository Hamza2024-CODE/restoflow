<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Domain A: Customer Invoicing, Sequences, Credit Notes & Legal Snapshot Fields
        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->string('legal_entity_form', 40)->nullable()->after('pos_max_cashier_discount_bps');
            $table->string('statistical_id_nis', 64)->nullable()->after('legal_entity_form');
            $table->string('tax_article_number', 64)->nullable()->after('statistical_id_nis');
            $table->string('share_capital_text', 120)->nullable()->after('tax_article_number');
            $table->string('tax_regime', 32)->default('tva_standard')->after('share_capital_text');
            $table->string('invoice_prefix', 16)->default('INV')->after('tax_regime');
            $table->string('credit_note_prefix', 16)->default('CN')->after('invoice_prefix');
            $table->string('invoice_number_format', 64)->default('{PREFIX}-{YYYY}-{SEQ:6}')->after('credit_note_prefix');
            $table->json('legal_footer_note')->nullable()->after('invoice_number_format');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('issued_by')->nullable()->after('order_id')->constrained('users')->nullOnDelete();
            $table->string('invoice_type', 24)->default('commercial_invoice')->after('invoice_number');
            $table->string('document_status', 24)->default('issued')->after('invoice_type'); // issued | partially_credited | fully_credited
            $table->unsignedTinyInteger('currency_minor_unit')->default(2)->after('currency_code');
            $table->unsignedBigInteger('paid_minor')->default(0)->after('total_minor');
            $table->unsignedBigInteger('remaining_minor')->default(0)->after('paid_minor');
            $table->unsignedBigInteger('credited_minor')->default(0)->after('remaining_minor');
            $table->foreignId('original_invoice_id')->nullable()->after('credited_minor')->constrained('invoices')->nullOnDelete();
            $table->unsignedSmallInteger('sequence_year')->nullable()->after('original_invoice_id');
            $table->unsignedBigInteger('sequence_number')->nullable()->after('sequence_year');
            $table->string('format_template', 24)->default('a4')->after('pdf_path');
            $table->char('pdf_hash_sha256', 64)->nullable()->after('format_template');
            $table->json('payment_snapshot')->nullable()->after('tax_breakdown');
            $table->json('legal_snapshot')->nullable()->after('payment_snapshot');
            $table->boolean('is_immutable')->default(true)->after('legal_snapshot');

            $table->index(['restaurant_id', 'document_status', 'issued_at'], 'invoices_tenant_doc_status_idx');
            $table->unique(['restaurant_id', 'invoice_type', 'sequence_year', 'sequence_number'], 'invoices_tenant_seq_unique');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->unsignedBigInteger('order_item_id')->nullable()->after('invoice_id');
            $table->unsignedBigInteger('unit_extras_minor')->default(0)->after('unit_price_minor');
            $table->unsignedSmallInteger('tax_rate_bps')->default(0)->after('extras_snapshot');
            $table->unsignedBigInteger('tax_minor')->default(0)->after('tax_rate_bps');
            $table->unsignedInteger('credited_quantity')->default(0)->after('quantity');
            $table->unsignedBigInteger('credited_minor')->default(0)->after('line_total_minor');
        });

        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('document_type', 32); // commercial_invoice | simplified_receipt | credit_note
            $table->unsignedSmallInteger('sequence_year');
            $table->string('prefix', 16);
            $table->string('format_pattern', 64)->default('{PREFIX}-{YYYY}-{SEQ:6}');
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestamps();

            $table->unique(['restaurant_id', 'document_type', 'sequence_year'], 'inv_seq_tenant_type_year_unique');
        });

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('pos_refund_id')->nullable()->constrained('pos_refunds')->nullOnDelete();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('credit_note_number', 40);
            $table->string('original_invoice_number', 40);
            $table->string('credit_type', 24)->default('partial'); // full | partial | item
            $table->string('status', 24)->default('issued');
            $table->char('currency_code', 3)->default('DZD');
            $table->unsignedTinyInteger('currency_minor_unit')->default(2);
            $table->string('locale', 10)->default('en');
            $table->unsignedBigInteger('subtotal_reversed_minor');
            $table->unsignedBigInteger('tax_reversed_minor')->default(0);
            $table->unsignedBigInteger('service_reversed_minor')->default(0);
            $table->unsignedBigInteger('total_credited_minor');
            $table->string('reason', 500);
            $table->json('restaurant_snapshot');
            $table->json('customer_snapshot');
            $table->json('legal_snapshot');
            $table->string('pdf_path', 500)->nullable();
            $table->char('pdf_hash_sha256', 64)->nullable();
            $table->timestamp('issued_at');
            $table->timestamps();

            $table->unique(['restaurant_id', 'credit_note_number'], 'credit_notes_tenant_number_unique');
            $table->index(['restaurant_id', 'invoice_id'], 'credit_notes_tenant_invoice_idx');
        });

        Schema::create('credit_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('credit_note_id')->constrained('credit_notes')->cascadeOnDelete();
            $table->foreignId('invoice_item_id')->nullable()->constrained('invoice_items')->nullOnDelete();
            $table->json('product_name');
            $table->json('variation_name')->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedBigInteger('tax_reversed_minor')->default(0);
            $table->unsignedBigInteger('line_total_minor');
            $table->timestamps();

            $table->index(['restaurant_id', 'credit_note_id'], 'cn_items_tenant_cn_idx');
        });

        Schema::create('invoice_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->unsignedBigInteger('allocated_minor');
            $table->char('currency_code', 3)->default('DZD');
            $table->string('payment_method', 32);
            $table->timestamp('allocated_at');
            $table->timestamps();

            $table->unique(['invoice_id', 'payment_id'], 'ipa_invoice_payment_unique');
        });

        // Domain B: Platform Subscription Billing, Cycles, Platform Invoices, Events, Webhooks
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('past_due_at')->nullable()->after('ends_at');
            $table->timestamp('grace_ends_at')->nullable()->after('past_due_at');
            $table->foreignId('pending_plan_id')->nullable()->after('plan_id')->constrained('plans')->nullOnDelete();
            $table->string('pending_billing_cycle', 24)->nullable()->after('pending_plan_id');
            $table->timestamp('scheduled_change_at')->nullable()->after('pending_billing_cycle');
            $table->boolean('auto_renew')->default(true)->after('scheduled_change_at');
            $table->unsignedSmallInteger('billing_retry_count')->default(0)->after('auto_renew');
            $table->timestamp('last_retry_at')->nullable()->after('billing_retry_count');
            $table->timestamp('next_billing_at')->nullable()->after('last_retry_at');

            $table->index(['status', 'next_billing_at'], 'subscriptions_renewal_due_idx');
            $table->index(['status', 'grace_ends_at'], 'subscriptions_grace_idx');
        });

        Schema::create('subscription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('item_type', 32)->default('base_plan');
            $table->string('code', 64);
            $table->json('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedBigInteger('total_minor');
            $table->char('currency_code', 3)->default('DZD');
            $table->timestamps();

            $table->index(['subscription_id', 'restaurant_id'], 'sub_items_lookup_idx');
        });

        Schema::create('billing_cycles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('billing_cycle', 24);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 24)->default('invoiced'); // pending | invoiced | paid | past_due | failed | skipped
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->char('currency_code', 3)->default('DZD');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->char('idempotency_key', 64)->unique();
            $table->timestamps();

            $table->unique(['subscription_id', 'period_start', 'period_end'], 'billing_cycles_unique_period');
            $table->index(['status', 'next_retry_at'], 'billing_cycles_retry_idx');
        });

        Schema::create('platform_invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('billing_cycle_id')->nullable()->constrained('billing_cycles')->nullOnDelete();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('invoice_number', 40)->unique();
            $table->string('status', 24)->default('issued'); // issued | paid | past_due | void | refunded
            $table->char('currency_code', 3)->default('DZD');
            $table->unsignedTinyInteger('currency_minor_unit')->default(2);
            $table->string('locale', 10)->default('en');
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedSmallInteger('tax_rate_bps')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->unsignedBigInteger('paid_minor')->default(0);
            $table->unsignedBigInteger('remaining_minor')->default(0);
            $table->timestamp('issued_at');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('issuer_snapshot');
            $table->json('subscriber_snapshot');
            $table->json('plan_snapshot');
            $table->string('pdf_path', 500)->nullable();
            $table->char('pdf_hash_sha256', 64)->nullable();
            $table->timestamps();

            $table->index(['restaurant_id', 'status', 'issued_at'], 'plat_inv_tenant_status_idx');
        });

        Schema::create('subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 48);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at');

            $table->index(['subscription_id', 'occurred_at'], 'sub_events_sub_time_idx');
            $table->index(['restaurant_id', 'event_type'], 'sub_events_tenant_type_idx');
        });

        Schema::create('subscription_usage_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('billing_cycle_id')->nullable()->constrained('billing_cycles')->nullOnDelete();
            $table->unsignedInteger('menus_used')->default(0);
            $table->unsignedInteger('products_used')->default(0);
            $table->unsignedInteger('staff_used')->default(0);
            $table->unsignedInteger('tables_used')->default(0);
            $table->unsignedInteger('orders_count')->default(0);
            $table->timestamp('captured_at');

            $table->index(['subscription_id', 'captured_at'], 'sub_usage_lookup_idx');
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('provider', 64);
            $table->string('external_event_id', 128);
            $table->boolean('signature_valid')->default(false);
            $table->string('event_type', 64);
            $table->string('status', 24)->default('received'); // received | processed | ignored | rejected | failed
            $table->char('payload_hash', 64);
            $table->json('payload_sanitized');
            $table->text('error_message')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'external_event_id'], 'webhook_provider_event_unique');
            $table->index(['provider', 'status', 'received_at'], 'webhook_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('subscription_usage_snapshots');
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('platform_invoices');
        Schema::dropIfExists('billing_cycles');
        Schema::dropIfExists('subscription_items');

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex('subscriptions_grace_idx');
            $table->dropIndex('subscriptions_renewal_due_idx');
            $table->dropConstrainedForeignId('pending_plan_id');
            $table->dropColumn([
                'past_due_at',
                'grace_ends_at',
                'pending_billing_cycle',
                'scheduled_change_at',
                'auto_renew',
                'billing_retry_count',
                'last_retry_at',
                'next_billing_at',
            ]);
        });

        Schema::dropIfExists('invoice_payment_allocations');
        Schema::dropIfExists('credit_note_items');
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('invoice_sequences');

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn(['order_item_id', 'unit_extras_minor', 'tax_rate_bps', 'tax_minor', 'credited_quantity', 'credited_minor']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique('invoices_tenant_seq_unique');
            $table->dropIndex('invoices_tenant_doc_status_idx');
            $table->dropConstrainedForeignId('original_invoice_id');
            $table->dropConstrainedForeignId('issued_by');
            $table->dropColumn([
                'invoice_type',
                'document_status',
                'currency_minor_unit',
                'paid_minor',
                'remaining_minor',
                'credited_minor',
                'sequence_year',
                'sequence_number',
                'format_template',
                'pdf_hash_sha256',
                'payment_snapshot',
                'legal_snapshot',
                'is_immutable',
            ]);
        });

        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->dropColumn([
                'legal_entity_form',
                'statistical_id_nis',
                'tax_article_number',
                'share_capital_text',
                'tax_regime',
                'invoice_prefix',
                'credit_note_prefix',
                'invoice_number_format',
                'legal_footer_note',
            ]);
        });
    }
};
