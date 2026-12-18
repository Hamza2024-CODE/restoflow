<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeveloperAuthController;
use App\Http\Controllers\Api\V1\DeveloperContextController;
use App\Http\Controllers\Api\V1\DeveloperPortalController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\PublicWebsiteController;
use App\Http\Controllers\Api\V1\TenantContextController;
use Illuminate\Support\Facades\Route;

// Public health, pricing, interactive demos & contact endpoints
Route::get('/health', [HealthController::class, 'health'])->name('health');
Route::prefix('public')->name('public.')->group(function (): void {
    Route::get('/plans', [PublicWebsiteController::class, 'plans'])->name('plans');
    Route::get('/demos', [PublicWebsiteController::class, 'demos'])->name('demos');
    Route::post('/contact', [PublicWebsiteController::class, 'contact'])
        ->middleware('throttle:auth-login')
        ->name('contact');
});

// Tenant / Mobile authentication & restaurant onboarding
Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('/register-restaurant', [AuthController::class, 'registerRestaurant'])
        ->middleware('throttle:auth-login')
        ->name('register-restaurant');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth-login')
        ->name('login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    });
});

// Separate Developer Portal Authentication + MFA endpoints
Route::prefix('developer/auth')->name('developer.auth.')->group(function (): void {
    Route::post('/login', [DeveloperAuthController::class, 'login'])
        ->middleware('throttle:auth-login')
        ->name('login');

    Route::middleware(['auth:sanctum', 'throttle:mfa-verify'])->group(function (): void {
        Route::post('/mfa/setup', [DeveloperAuthController::class, 'setupMfa'])->name('mfa.setup');
        Route::post('/mfa/verify', [DeveloperAuthController::class, 'verifyMfa'])->name('mfa.verify');
        Route::post('/logout', [DeveloperAuthController::class, 'logout'])->name('logout');
    });
});

// Protected Developer Portal API
Route::prefix('developer')
    ->name('developer.')
    ->middleware(['auth:sanctum', 'developer'])
    ->group(function (): void {
        Route::get('/me', [DeveloperContextController::class, 'me'])
            ->middleware('permission:developer.dashboard.view')
            ->name('me');
        Route::get('/system/health', [DeveloperContextController::class, 'systemHealth'])
            ->middleware('permission:developer.health.view')
            ->name('system.health');
        Route::get('/dashboard', [DeveloperPortalController::class, 'dashboard'])
            ->middleware('permission:developer.dashboard.view')
            ->name('dashboard');

        // Restaurant approvals & lifecycle
        Route::get('/restaurants', [DeveloperPortalController::class, 'restaurants'])
            ->middleware('permission:developer.restaurants.view')
            ->name('restaurants.index');
        Route::get('/restaurants/{restaurant}', [DeveloperPortalController::class, 'showRestaurant'])
            ->middleware('permission:developer.restaurants.view')
            ->name('restaurants.show');
        Route::post('/restaurants/{restaurant}/approve', [DeveloperPortalController::class, 'approveRestaurant'])
            ->middleware('permission:developer.restaurants.manage')
            ->name('restaurants.approve');
        Route::post('/restaurants/{restaurant}/reject', [DeveloperPortalController::class, 'rejectRestaurant'])
            ->middleware('permission:developer.restaurants.manage')
            ->name('restaurants.reject');
        Route::post('/restaurants/{restaurant}/suspend', [DeveloperPortalController::class, 'suspendRestaurant'])
            ->middleware('permission:developer.restaurants.manage')
            ->name('restaurants.suspend');
        Route::post('/restaurants/{restaurant}/reactivate', [DeveloperPortalController::class, 'reactivateRestaurant'])
            ->middleware('permission:developer.restaurants.manage')
            ->name('restaurants.reactivate');

        // Subscriptions & Plans
        Route::get('/subscriptions', [DeveloperPortalController::class, 'subscriptions'])
            ->middleware('permission:developer.subscriptions.manage')
            ->name('subscriptions.index');
        Route::post('/subscriptions', [DeveloperPortalController::class, 'assignSubscription'])
            ->middleware('permission:developer.subscriptions.manage')
            ->name('subscriptions.store');
        Route::patch('/subscriptions/{subscription}', [DeveloperPortalController::class, 'updateSubscriptionStatus'])
            ->middleware('permission:developer.subscriptions.manage')
            ->name('subscriptions.update');
        Route::get('/plans', [DeveloperPortalController::class, 'plans'])
            ->middleware('permission:developer.plans.manage')
            ->name('plans.index');
        Route::patch('/plans/{plan}', [DeveloperPortalController::class, 'updatePlan'])
            ->middleware('permission:developer.plans.manage')
            ->name('plans.update');

        // Manual & Online Payment Verification
        Route::get('/payments', [DeveloperPortalController::class, 'payments'])
            ->middleware('permission:developer.payments.verify')
            ->name('payments.index');
        Route::post('/payments/{subscriptionPayment}/verify', [DeveloperPortalController::class, 'verifyPayment'])
            ->middleware('permission:developer.payments.verify')
            ->name('payments.verify');
        Route::post('/payments/{subscriptionPayment}/reject', [DeveloperPortalController::class, 'rejectPayment'])
            ->middleware('permission:developer.payments.verify')
            ->name('payments.reject');

        // Account Management
        Route::get('/users', [DeveloperPortalController::class, 'users'])
            ->middleware('permission:developer.users.manage')
            ->name('users.index');
        Route::patch('/users/{user}/status', [DeveloperPortalController::class, 'updateUserStatus'])
            ->middleware('permission:developer.users.manage')
            ->name('users.status');

        // Audit, Security & Login Logs
        Route::get('/audit-logs', [DeveloperPortalController::class, 'auditLogs'])
            ->middleware('permission:developer.audit.view')
            ->name('audit-logs.index');
        Route::get('/security-events', [DeveloperPortalController::class, 'securityEvents'])
            ->middleware('permission:developer.security.view')
            ->name('security-events.index');
        Route::get('/login-attempts', [DeveloperPortalController::class, 'loginAttempts'])
            ->middleware('permission:developer.security.view')
            ->name('login-attempts.index');

        // Support Tickets & Public Contact Inquiries
        Route::get('/support/tickets', [DeveloperPortalController::class, 'supportTickets'])
            ->middleware('permission:developer.support.manage')
            ->name('support.tickets.index');
        Route::post('/support/tickets/{supportTicket}/reply', [DeveloperPortalController::class, 'replySupportTicket'])
            ->middleware('permission:developer.support.manage')
            ->name('support.tickets.reply');
        Route::patch('/support/tickets/{supportTicket}/status', [DeveloperPortalController::class, 'updateSupportTicketStatus'])
            ->middleware('permission:developer.support.manage')
            ->name('support.tickets.status');
        Route::get('/support/inquiries', [DeveloperPortalController::class, 'contactInquiries'])
            ->middleware('permission:developer.support.manage')
            ->name('support.inquiries.index');
        Route::patch('/support/inquiries/{contactInquiry}', [DeveloperPortalController::class, 'updateContactInquiry'])
            ->middleware('permission:developer.support.manage')
            ->name('support.inquiries.update');

        // Platform Settings
        Route::get('/settings', [DeveloperPortalController::class, 'settings'])
            ->middleware('permission:developer.settings.manage')
            ->name('settings.index');
        Route::patch('/settings', [DeveloperPortalController::class, 'updateSettings'])
            ->middleware('permission:developer.settings.manage')
            ->name('settings.update');
    });

// Tenant-isolated Restaurant Management & Operational API
Route::prefix('restaurant')
    ->name('restaurant.')
    ->middleware(['auth:sanctum', 'tenant'])
    ->group(function (): void {
        Route::get('/context', [TenantContextController::class, 'context'])
            ->middleware('permission:restaurant.dashboard.view')
            ->name('context');

        Route::get('/menus', [TenantContextController::class, 'menus'])
            ->middleware('permission:menu.manage')
            ->name('menus.index');
        Route::post('/menus', [TenantContextController::class, 'storeMenu'])
            ->middleware(['tenant.operational', 'permission:menu.manage'])
            ->name('menus.store');
        Route::get('/menus/{menu}', [TenantContextController::class, 'showMenu'])
            ->middleware('permission:menu.manage')
            ->name('menus.show');
    });
