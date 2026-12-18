<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signage_screens', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('menu_id')->nullable()->constrained('menus')->nullOnDelete();
            $table->string('name', 120);
            $table->string('code', 40);
            $table->string('public_token', 64)->unique();
            $table->string('resolution_preset', 24)->default('1920x1080'); // 1920x1080 | 2560x1440 | 3840x2160
            $table->string('orientation', 16)->default('landscape'); // landscape | portrait
            $table->string('theme_preset', 32)->default('dark_bistro'); // dark_bistro | warm_editorial | clean_light | high_contrast_kds
            $table->string('locale', 10)->default('en');
            $table->unsignedSmallInteger('slide_duration_seconds')->default(8);
            $table->string('transition_style', 16)->default('fade'); // fade | slide | none
            $table->unsignedSmallInteger('refresh_interval_seconds')->default(30);
            $table->boolean('is_active')->default(true);
            $table->boolean('show_prices')->default(true);
            $table->boolean('show_qr_order_callout')->default(true);
            $table->boolean('show_kitchen_ready_strip')->default(false);
            $table->timestamp('last_ping_at')->nullable();
            $table->json('settings_json')->nullable();
            $table->timestamps();

            $table->unique(['restaurant_id', 'code'], 'signage_screens_tenant_code_unique');
            $table->index(['restaurant_id', 'is_active'], 'signage_screens_tenant_active_idx');
        });

        Schema::create('signage_slides', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('signage_screen_id')->constrained('signage_screens')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('slide_type', 32)->default('featured_menu'); // featured_menu | category_spotlight | promo_banner | kitchen_queue
            $table->json('title');
            $table->json('subtitle')->nullable();
            $table->json('badge_text')->nullable();
            $table->json('product_ids')->nullable();
            $table->string('image_url', 500)->nullable();
            $table->unsignedSmallInteger('duration_seconds')->default(8);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['signage_screen_id', 'is_active', 'sort_order'], 'signage_slides_order_idx');
            $table->index(['restaurant_id', 'signage_screen_id'], 'signage_slides_tenant_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signage_slides');
        Schema::dropIfExists('signage_screens');
    }
};
