<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('status');
            $table->index(['restaurant_id', 'is_active', 'sort_order'], 'restaurant_tables_active_sort_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('menu_id')->nullable()->after('qr_code_id')->constrained('menus')->nullOnDelete();
            $table->string('idempotency_key', 80)->nullable()->after('tracking_token');
            $table->char('idempotency_hash', 64)->nullable()->after('idempotency_key');

            $table->unique(['restaurant_id', 'idempotency_key'], 'orders_tenant_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique('orders_tenant_idempotency_unique');
            $table->dropForeign(['menu_id']);
            $table->dropColumn(['menu_id', 'idempotency_key', 'idempotency_hash']);
        });

        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->dropIndex('restaurant_tables_active_sort_idx');
            $table->dropColumn('is_active');
        });
    }
};
