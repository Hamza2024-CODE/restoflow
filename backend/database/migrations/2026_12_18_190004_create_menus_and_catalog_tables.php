<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_themes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('thumbnail_path', 500)->nullable();
            $table->boolean('is_system')->default(true);
            $table->boolean('is_active')->default(true);
            $table->json('default_schema');
            $table->timestamps();
        });

        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('theme_id')->nullable()->constrained('menu_themes')->nullOnDelete();
            $table->json('name');
            $table->string('slug', 120);
            $table->json('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('display_mode', 32)->default('standard'); // standard | tv_signage | kiosk
            $table->json('draft_config')->nullable();
            $table->json('published_config')->nullable();
            $table->unsignedInteger('published_version')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['restaurant_id', 'slug'], 'menus_tenant_slug_unique');
            $table->index(['restaurant_id', 'is_active'], 'menus_tenant_active_idx');
        });

        Schema::create('menu_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('config_json');
            $table->string('change_summary', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->unique(['menu_id', 'version_number'], 'menu_versions_unique');
            $table->index(['restaurant_id', 'menu_id'], 'menu_versions_tenant_menu_idx');
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('menu_id')->nullable()->constrained('menus')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('image_path', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->json('availability_schedule')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['restaurant_id', 'is_active', 'sort_order'], 'categories_tenant_active_sort_idx');
            $table->index(['restaurant_id', 'menu_id'], 'categories_tenant_menu_idx');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('sku', 64)->nullable();
            $table->json('name');
            $table->json('description')->nullable();
            $table->unsignedBigInteger('base_price_minor');
            $table->unsignedBigInteger('compare_at_price_minor')->nullable();
            $table->unsignedSmallInteger('prep_time_minutes')->nullable();
            $table->unsignedSmallInteger('calories')->nullable();
            $table->json('allergens')->nullable();
            $table->json('tags')->nullable();
            $table->boolean('is_available')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('availability_schedule')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['restaurant_id', 'category_id', 'is_available', 'sort_order'], 'products_catalog_idx');
            $table->index(['restaurant_id', 'is_featured', 'is_available'], 'products_featured_idx');
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('disk', 32)->default('public');
            $table->string('path', 500);
            $table->json('alt_text')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['restaurant_id', 'product_id', 'is_primary'], 'product_images_lookup_idx');
        });

        Schema::create('product_variations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->json('name');
            $table->string('pricing_mode', 20)->default('override'); // override | delta
            $table->unsignedBigInteger('price_minor')->default(0);
            $table->bigInteger('price_delta_minor')->default(0);
            $table->string('sku', 64)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_available')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['restaurant_id', 'product_id', 'sort_order'], 'product_variations_lookup_idx');
        });

        Schema::create('product_extras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
            $table->json('extra_group_name')->nullable();
            $table->json('name');
            $table->unsignedBigInteger('price_minor')->default(0);
            $table->unsignedSmallInteger('max_quantity')->default(1);
            $table->boolean('is_available')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['restaurant_id', 'product_id', 'is_available'], 'product_extras_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_extras');
        Schema::dropIfExists('product_variations');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('menu_versions');
        Schema::dropIfExists('menus');
        Schema::dropIfExists('menu_themes');
    }
};
