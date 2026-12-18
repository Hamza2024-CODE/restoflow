<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('model_3d_path', 500)->nullable()->after('tags');
            $table->string('model_3d_poster_path', 500)->nullable()->after('model_3d_path');
            $table->json('model_3d_config')->nullable()->after('model_3d_poster_path');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['model_3d_path', 'model_3d_poster_path', 'model_3d_config']);
        });
    }
};
