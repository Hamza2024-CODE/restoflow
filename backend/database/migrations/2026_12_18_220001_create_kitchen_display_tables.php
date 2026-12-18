<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kitchen_stations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('code', 40);
            $table->json('name');
            $table->string('color', 16)->default('#3B82F6');
            $table->string('icon', 40)->default('Flame');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['restaurant_id', 'code'], 'kitchen_stations_tenant_code_unique');
            $table->index(['restaurant_id', 'is_active', 'sort_order'], 'kitchen_stations_active_sort_idx');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('kitchen_station_id')
                ->nullable()
                ->after('parent_id')
                ->constrained('kitchen_stations')
                ->nullOnDelete();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('kitchen_station_id')
                ->nullable()
                ->after('category_id')
                ->constrained('kitchen_stations')
                ->nullOnDelete();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedSmallInteger('priority_score')->default(100)->after('priority');
            $table->string('priority_reason', 64)->nullable()->after('priority_score');
            $table->timestamp('kitchen_received_at')->nullable()->after('estimated_prep_minutes');
            $table->unsignedInteger('delay_minutes')->default(0)->after('completed_at');
            $table->boolean('is_delayed')->default(false)->after('delay_minutes');
            $table->timestamp('kds_updated_at')->nullable()->after('is_delayed');

            $table->index(['restaurant_id', 'status', 'priority_score', 'created_at'], 'orders_kds_priority_idx');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('kitchen_station_id')
                ->nullable()
                ->after('product_variation_id')
                ->constrained('kitchen_stations')
                ->nullOnDelete();
            $table->json('station_name_snapshot')->nullable()->after('variation_name_snapshot');
            $table->string('kitchen_status', 24)->default('pending')->after('notes'); // pending | preparing | completed
            $table->boolean('requires_kitchen')->default(true)->after('kitchen_status');
            $table->timestamp('started_at')->nullable()->after('requires_kitchen');
            $table->timestamp('completed_at')->nullable()->after('started_at');
            $table->unsignedInteger('prep_duration_seconds')->nullable()->after('completed_at');
            $table->foreignId('started_by')->nullable()->after('prep_duration_seconds')->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->after('started_by')->constrained('users')->nullOnDelete();

            $table->index(['restaurant_id', 'kitchen_station_id', 'kitchen_status'], 'order_items_kds_station_idx');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('order_items_kds_station_idx');
            $table->dropConstrainedForeignId('completed_by');
            $table->dropConstrainedForeignId('started_by');
            $table->dropConstrainedForeignId('kitchen_station_id');
            $table->dropColumn([
                'station_name_snapshot',
                'kitchen_status',
                'requires_kitchen',
                'started_at',
                'completed_at',
                'prep_duration_seconds',
            ]);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_kds_priority_idx');
            $table->dropColumn([
                'priority_score',
                'priority_reason',
                'kitchen_received_at',
                'delay_minutes',
                'is_delayed',
                'kds_updated_at',
            ]);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kitchen_station_id');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kitchen_station_id');
        });

        Schema::dropIfExists('kitchen_stations');
    }
};
