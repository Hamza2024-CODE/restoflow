<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->unique()->after('id');
            $table->string('phone', 32)->nullable()->after('email');
            $table->string('account_scope', 32)->default('tenant_member')->after('password');
            $table->string('status', 32)->default('active')->after('account_scope');
            $table->string('locale', 10)->default('en')->after('status');

            // Mandatory MFA support for platform developer accounts & optional for managers
            $table->boolean('mfa_enabled')->default(false)->after('locale');
            $table->text('mfa_secret')->nullable()->after('mfa_enabled');
            $table->text('mfa_recovery_codes')->nullable()->after('mfa_secret');
            $table->timestamp('mfa_confirmed_at')->nullable()->after('mfa_recovery_codes');

            $table->timestamp('last_login_at')->nullable()->after('mfa_confirmed_at');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->unsignedSmallInteger('failed_login_count')->default(0)->after('last_login_ip');
            $table->timestamp('locked_until')->nullable()->after('failed_login_count');
            $table->softDeletes();

            $table->index(['account_scope', 'status'], 'users_scope_status_idx');
            $table->index('phone', 'users_phone_idx');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_scope_status_idx');
            $table->dropIndex('users_phone_idx');
            $table->dropSoftDeletes();
            $table->dropColumn([
                'uuid',
                'phone',
                'account_scope',
                'status',
                'locale',
                'mfa_enabled',
                'mfa_secret',
                'mfa_recovery_codes',
                'mfa_confirmed_at',
                'last_login_at',
                'last_login_ip',
                'failed_login_count',
                'locked_until',
            ]);
        });
    }
};
