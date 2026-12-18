<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurants', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('slug', 120)->unique();
            $table->string('name', 160);
            $table->json('translations')->nullable(); // {"ar": {"name": ..., "description": ...}, "fr": ..., "en": ...}
            $table->string('legal_name', 191)->nullable();
            $table->string('logo_path', 500)->nullable();
            $table->string('cover_path', 500)->nullable();
            $table->string('email', 191);
            $table->string('phone', 32);
            $table->string('secondary_phone', 32)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('address_line', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state_province', 100)->nullable();
            $table->string('postal_code', 32)->nullable();
            $table->char('country_code', 2)->default('DZ');
            $table->string('commercial_register_number', 100)->nullable();
            $table->string('tax_id_number', 100)->nullable();
            $table->char('currency_code', 3)->default('DZD');
            $table->unsignedTinyInteger('currency_minor_unit')->default(2);
            $table->string('default_locale', 10)->default('en');
            $table->string('timezone', 64)->default('Africa/Algiers');
            $table->string('status', 32)->default('pending_approval');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
            $table->json('opening_hours')->nullable();
            $table->json('metadata')->nullable(); // custom_domain, white_label, onboarding_notes
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at'], 'restaurants_status_created_idx');
            $table->index('city', 'restaurants_city_idx');
        });

        Schema::table('api_token_sessions', function (Blueprint $table) {
            $table->foreign('restaurant_id')
                ->references('id')
                ->on('restaurants')
                ->nullOnDelete();
        });

        Schema::create('restaurant_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->string('status', 32)->default('active'); // invited | active | suspended
            $table->string('pin_code_hash', 255)->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('joined_at')->nullable();
            $table->json('custom_permissions')->nullable(); // {"grant": [...], "revoke": [...]}
            $table->timestamps();

            $table->unique(['restaurant_id', 'user_id'], 'restaurant_memberships_unique');
            $table->index(['user_id', 'status'], 'restaurant_memberships_user_status_idx');
            $table->index(['restaurant_id', 'status'], 'restaurant_memberships_tenant_status_idx');
        });

        Schema::create('restaurant_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->unique()->constrained('restaurants')->cascadeOnDelete();
            $table->unsignedInteger('tax_rate_bps')->default(0); // basis points: 1900 = 19.00%
            $table->boolean('tax_inclusive')->default(true);
            $table->unsignedInteger('service_charge_bps')->default(0);
            $table->string('order_prefix', 12)->default('ORD');
            $table->boolean('auto_accept_orders')->default(false);
            $table->boolean('allow_dine_in')->default(true);
            $table->boolean('allow_takeaway')->default(true);
            $table->boolean('allow_pickup')->default(true);
            $table->boolean('require_customer_phone')->default(true);
            $table->boolean('kds_sound_enabled')->default(true);
            $table->string('kds_sound_profile', 40)->default('chime_standard');
            $table->unsignedSmallInteger('kds_auto_refresh_seconds')->default(5);
            $table->json('invoice_footer_text')->nullable();
            $table->unsignedSmallInteger('printer_paper_width_mm')->default(80);
            $table->json('supported_locales')->nullable();
            $table->boolean('online_payment_enabled')->default(false);
            $table->boolean('cash_payment_enabled')->default(true);
            $table->json('future_modules')->nullable();
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->unsignedBigInteger('price_monthly_minor')->default(0);
            $table->unsignedBigInteger('price_yearly_minor')->default(0);
            $table->char('currency_code', 3)->default('DZD');
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedInteger('max_menus')->default(1);
            $table->unsignedInteger('max_products')->default(30);
            $table->unsignedInteger('max_staff')->default(3);
            $table->unsignedInteger('max_tables')->default(10);
            $table->json('features');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'plans_active_sort_idx');
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('status', 32)->default('pending'); // pending | approved | active | expired | suspended | cancelled
            $table->string('billing_cycle', 32)->default('monthly'); // trial | monthly | yearly | custom
            $table->string('activation_method', 32)->default('manual_developer'); // trial | manual_developer | online_gateway
            $table->unsignedBigInteger('price_minor')->default(0);
            $table->char('currency_code', 3)->default('DZD');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->json('plan_snapshot')->nullable();
            $table->timestamps();

            $table->index(['restaurant_id', 'status'], 'subscriptions_tenant_status_idx');
            $table->index(['status', 'ends_at'], 'subscriptions_status_ends_idx');
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency_code', 3)->default('DZD');
            $table->string('payment_method', 40); // manual_transfer | cash | online_gateway
            $table->string('status', 32)->default('pending'); // pending | submitted | verified | rejected | refunded
            $table->string('reference_number', 120)->nullable();
            $table->string('proof_file_path', 500)->nullable();
            $table->string('gateway_provider', 64)->nullable();
            $table->string('gateway_transaction_id', 160)->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['restaurant_id', 'status'], 'sub_payments_tenant_status_idx');
            $table->index(['subscription_id', 'status'], 'sub_payments_sub_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('restaurant_settings');
        Schema::dropIfExists('restaurant_memberships');

        Schema::table('api_token_sessions', function (Blueprint $table) {
            $table->dropForeign(['restaurant_id']);
        });

        Schema::dropIfExists('restaurants');
    }
};
