<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('code', 32);
            $table->json('name');
            $table->string('zone', 64)->nullable();
            $table->unsignedSmallInteger('capacity')->default(4);
            $table->string('status', 32)->default('available'); // available | occupied | reserved | disabled
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['restaurant_id', 'code'], 'restaurant_tables_unique');
            $table->index(['restaurant_id', 'status'], 'restaurant_tables_status_idx');
        });

        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('code', 64)->nullable();
            $table->json('name');
            $table->string('discount_type', 24); // percentage_bps | fixed_minor
            $table->unsignedBigInteger('value');
            $table->unsignedBigInteger('min_order_minor')->default(0);
            $table->unsignedBigInteger('max_discount_minor')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['restaurant_id', 'code'], 'discounts_tenant_code_unique');
            $table->index(['restaurant_id', 'is_active', 'starts_at', 'ends_at'], 'discounts_active_window_idx');
        });

        Schema::create('promotional_campaigns', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('banner_image_path', 500)->nullable();
            $table->foreignId('discount_id')->nullable()->constrained('discounts')->nullOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('target_channels')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['restaurant_id', 'is_active', 'starts_at', 'ends_at'], 'campaigns_active_window_idx');
        });

        Schema::create('qr_codes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('table_id')->nullable()->constrained('restaurant_tables')->nullOnDelete();
            $table->foreignId('menu_id')->nullable()->constrained('menus')->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('promotional_campaigns')->nullOnDelete();
            $table->string('qr_type', 32); // restaurant | table | takeaway | campaign
            $table->string('label', 120);
            $table->char('token', 64)->unique();
            $table->string('target_path', 255);
            $table->unsignedBigInteger('scan_count')->default(0);
            $table->timestamp('last_scanned_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['restaurant_id', 'qr_type', 'is_active'], 'qr_codes_tenant_type_idx');
            $table->index(['token', 'is_active'], 'qr_codes_token_active_idx');
        });

        Schema::create('qr_scan_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('qr_code_id')->constrained('qr_codes')->cascadeOnDelete();
            $table->foreignId('table_id')->nullable()->constrained('restaurant_tables')->nullOnDelete();
            $table->char('ip_hash', 64);
            $table->string('user_agent', 500)->nullable();
            $table->string('locale', 10)->nullable();
            $table->timestamp('scanned_at');

            $table->index(['restaurant_id', 'scanned_at'], 'qr_scan_logs_tenant_time_idx');
            $table->index(['qr_code_id', 'scanned_at'], 'qr_scan_logs_qr_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_scan_logs');
        Schema::dropIfExists('qr_codes');
        Schema::dropIfExists('promotional_campaigns');
        Schema::dropIfExists('discounts');
        Schema::dropIfExists('restaurant_tables');
    }
};
