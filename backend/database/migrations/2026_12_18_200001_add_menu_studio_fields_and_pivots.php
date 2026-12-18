<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menus', function (Blueprint $table) {
            $table->string('status', 24)->default('draft')->after('is_active'); // draft | published | archived
            $table->string('default_locale', 10)->nullable()->after('display_mode');
            $table->json('availability_schedule')->nullable()->after('default_locale');
            $table->json('seo_meta')->nullable()->after('availability_schedule');

            $table->index(['restaurant_id', 'status', 'is_active'], 'menus_tenant_status_active_idx');
        });

        Schema::create('menu_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            $table->unique(['menu_id', 'category_id'], 'menu_categories_unique');
            $table->index(['restaurant_id', 'menu_id', 'sort_order'], 'menu_categories_order_idx');
        });

        Schema::create('menu_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->timestamps();

            $table->unique(['menu_id', 'product_id'], 'menu_products_unique');
            $table->index(['restaurant_id', 'menu_id', 'category_id', 'sort_order'], 'menu_products_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_products');
        Schema::dropIfExists('menu_categories');

        Schema::table('menus', function (Blueprint $table) {
            $table->dropIndex('menus_tenant_status_active_idx');
            $table->dropColumn(['status', 'default_locale', 'availability_schedule', 'seo_meta']);
        });
    }
};
