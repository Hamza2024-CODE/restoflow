<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('guard_scope', 32)->default('restaurant'); // platform | restaurant
            $table->json('display_name');
            $table->string('description', 500)->nullable();
            $table->boolean('is_system')->default(true);
            $table->timestamps();

            $table->index('guard_scope', 'roles_guard_scope_idx');
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('module', 64);
            $table->string('guard_scope', 32)->default('restaurant'); // platform | restaurant
            $table->string('description', 500)->nullable();
            $table->timestamps();

            $table->index(['guard_scope', 'module'], 'permissions_scope_module_idx');
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();

            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('user_platform_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'role_id'], 'user_platform_roles_unique');
        });

        Schema::create('login_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('email', 191);
            $table->string('ip_address', 45);
            $table->string('user_agent', 500)->nullable();
            $table->string('login_context', 40); // developer | restaurant | mobile_manager | mobile_kitchen
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('successful')->default(false);
            $table->string('failure_reason', 120)->nullable();
            $table->timestamp('attempted_at');

            $table->index(['email', 'attempted_at'], 'login_attempts_email_time_idx');
            $table->index(['ip_address', 'attempted_at'], 'login_attempts_ip_time_idx');
            $table->index(['login_context', 'successful', 'attempted_at'], 'login_attempts_context_idx');
        });

        Schema::create('api_token_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('token_id')->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('restaurant_id')->nullable();
            $table->string('client_app', 40)->default('web'); // web | manager_android | kitchen_android
            $table->string('device_name', 120)->nullable();
            $table->string('app_version', 32)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->boolean('mfa_verified')->default(false);
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'client_app'], 'api_token_sessions_user_app_idx');
            $table->index(['restaurant_id', 'revoked_at'], 'api_token_sessions_tenant_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_token_sessions');
        Schema::dropIfExists('login_attempts');
        Schema::dropIfExists('user_platform_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
