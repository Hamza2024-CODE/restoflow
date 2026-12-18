<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeveloperAuthController;
use App\Http\Controllers\Api\V1\DeveloperContextController;
use App\Http\Controllers\Api\V1\DeveloperPortalController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\PlatformBillingController;
use App\Http\Controllers\Api\V1\PublicAppController;
use App\Http\Controllers\Api\V1\PublicDisplayController;
use App\Http\Controllers\Api\V1\PublicMenuController;
use App\Http\Controllers\Api\V1\PublicOrderingController;
use App\Http\Controllers\Api\V1\PublicWebsiteController;
use App\Http\Controllers\Api\V1\Restaurant\KitchenController;
use App\Http\Controllers\Api\V1\Restaurant\MenuStudioController;
use App\Http\Controllers\Api\V1\Restaurant\PosRefundAndReportController;
use App\Http\Controllers\Api\V1\Restaurant\PosRegisterController;
use App\Http\Controllers\Api\V1\Restaurant\PosTerminalController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantAnalyticsController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantAuditController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantBillingSupportController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantCatalogController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantDashboardController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantDiscountController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantInvoiceController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantOrderController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantQrCodeController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantSignageController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantStaffController;
use App\Http\Controllers\Api\V1\Restaurant\RestaurantTableController;
use App\Http\Controllers\Api\V1\TenantContextController;
use Illuminate\Support\Facades\Route;

// Public health, pricing, interactive demos & contact endpoints
Route::get('/health', [HealthController::class, 'health'])->name('health');
Route::prefix('public')->name('public.')->group(function (): void {
    Route::get('/plans', [PublicWebsiteController::class, 'plans'])->name('plans');
    Route::get('/demos', [PublicWebsiteController::class, 'demos'])->name('demos');
    Route::get('/apps', [PublicAppController::class, 'catalog'])->name('apps.index');
    Route::get('/apps/{app}/download', [PublicAppController::class, 'download'])->name('apps.download');
    Route::get('/display/{token}', [PublicDisplayController::class, 'show'])
        ->middleware('throttle:public-qr')
        ->name('display.show');
    Route::get('/menus/{restaurantSlug}/{menuSlug?}', [PublicMenuController::class, 'show'])
        ->name('menus.show');
    Route::get('/qr/{token}', [PublicOrderingController::class, 'resolveQr'])
        ->middleware('throttle:public-qr')
        ->name('qr.resolve');
    Route::post('/orders/preview-totals', [PublicOrderingController::class, 'previewTotals'])
        ->middleware('throttle:public-order')
        ->name('orders.preview-totals');
    Route::post('/orders', [PublicOrderingController::class, 'store'])
        ->middleware('throttle:public-order')
        ->name('orders.store');
    Route::get('/orders/track/{trackingToken}', [PublicOrderingController::class, 'track'])
        ->middleware('throttle:public-qr')
        ->name('orders.track');
    Route::post('/orders/track/{trackingToken}/cancel', [PublicOrderingController::class, 'cancel'])
        ->middleware('throttle:public-order')
        ->name('orders.cancel');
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

        // Phase 8: Platform Billing Administration & Webhook Reconciliation
        Route::prefix('billing')->name('billing.')->group(function (): void {
            Route::get('/invoices', [PlatformBillingController::class, 'developerInvoices'])
                ->middleware('permission:platform.billing.manage')
                ->name('invoices.index');
            Route::post('/invoices/{platformInvoice}/mark-paid', [PlatformBillingController::class, 'developerMarkInvoicePaid'])
                ->middleware('permission:platform.billing.reconcile')
                ->name('invoices.mark-paid');
            Route::get('/webhooks', [PlatformBillingController::class, 'developerWebhooks'])
                ->middleware('permission:platform.billing.reconcile')
                ->name('webhooks.index');
            Route::post('/process-cycles', [PlatformBillingController::class, 'developerProcessCycles'])
                ->middleware('permission:platform.billing.manage')
                ->name('process-cycles');
        });
    });

// Phase 8: Public HMAC-Signed Payment Gateway Webhooks (no session auth; cryptographic verification required)
Route::post('/webhooks/payments/{provider}', [PaymentWebhookController::class, 'handle'])
    ->middleware('throttle:public-qr')
    ->name('webhooks.payments');

// Phase 8: Domain B — Tenant Platform Subscription Billing (accessible even during past_due / grace / suspended)
Route::prefix('platform')
    ->name('platform.')
    ->middleware(['auth:sanctum', 'tenant'])
    ->group(function (): void {
        Route::get('/plans', [PlatformBillingController::class, 'plans'])->name('plans');
        Route::get('/gateways', [PlatformBillingController::class, 'gateways'])->name('gateways');
        Route::get('/subscription', [PlatformBillingController::class, 'subscription'])->name('subscription.show');
        Route::post('/subscription/subscribe', [PlatformBillingController::class, 'subscribe'])->name('subscription.subscribe');
        Route::post('/subscription/change-plan', [PlatformBillingController::class, 'changePlan'])->name('subscription.change-plan');
        Route::post('/subscription/cancel', [PlatformBillingController::class, 'cancel'])->name('subscription.cancel');

        Route::prefix('billing')->name('billing.')->group(function (): void {
            Route::get('/invoices', [PlatformBillingController::class, 'invoices'])->name('invoices.index');
            Route::get('/invoices/{platformInvoice}', [PlatformBillingController::class, 'showInvoice'])->name('invoices.show');
            Route::get('/invoices/{platformInvoice}/pdf', [PlatformBillingController::class, 'invoicePdf'])->name('invoices.pdf');
            Route::get('/payments', [PlatformBillingController::class, 'payments'])->name('payments.index');
            Route::get('/cycles', [PlatformBillingController::class, 'cycles'])->name('cycles.index');
        });
    });

// Tenant-isolated Restaurant Management & Operational API
Route::prefix('restaurant')
    ->name('restaurant.')
    ->middleware(['auth:sanctum', 'tenant'])
    ->group(function (): void {
        Route::get('/context', [TenantContextController::class, 'context'])
            ->middleware('permission:restaurant.dashboard.view')
            ->name('context');

        Route::get('/menus', [MenuStudioController::class, 'index'])
            ->middleware('permission:menu.manage')
            ->name('menus.index');
        Route::get('/menu-themes', [MenuStudioController::class, 'themes'])
            ->middleware('permission:menu.manage')
            ->name('menu-themes.index');
        Route::post('/menus', [MenuStudioController::class, 'store'])
            ->middleware(['tenant.operational', 'permission:menu.manage'])
            ->name('menus.store');
        Route::get('/menus/{menu}', [MenuStudioController::class, 'show'])
            ->middleware('permission:menu.manage')
            ->name('menus.show');
        Route::patch('/menus/{menu}/draft', [MenuStudioController::class, 'saveDraft'])
            ->middleware('permission:menu.studio.edit')
            ->name('menus.draft');
        Route::patch('/menus/{menu}/catalog-order', [MenuStudioController::class, 'syncOrder'])
            ->middleware('permission:menu.studio.edit')
            ->name('menus.catalog-order');
        Route::post('/menus/{menu}/publish', [MenuStudioController::class, 'publish'])
            ->middleware(['tenant.operational', 'permission:menu.publish'])
            ->name('menus.publish');
        Route::post('/menus/{menu}/unpublish', [MenuStudioController::class, 'unpublish'])
            ->middleware('permission:menu.publish')
            ->name('menus.unpublish');
        Route::post('/menus/{menu}/archive', [MenuStudioController::class, 'archive'])
            ->middleware('permission:menu.manage')
            ->name('menus.archive');
        Route::post('/menus/{menu}/duplicate', [MenuStudioController::class, 'duplicate'])
            ->middleware(['tenant.operational', 'permission:menu.manage'])
            ->name('menus.duplicate');
        Route::post('/menus/{menu}/versions/{version}/restore', [MenuStudioController::class, 'restoreVersion'])
            ->middleware('permission:menu.studio.edit')
            ->name('menus.versions.restore');
        Route::post('/menus/{menu}/banner', [MenuStudioController::class, 'uploadBanner'])
            ->middleware(['tenant.operational', 'permission:menu.studio.edit'])
            ->name('menus.banner');
        Route::delete('/menus/{menu}', [MenuStudioController::class, 'destroy'])
            ->middleware('permission:menu.manage')
            ->name('menus.destroy');

        // Phase 3: Restaurant Dashboard, Profile, Branding & Settings
        Route::get('/dashboard', [RestaurantDashboardController::class, 'dashboard'])
            ->middleware('permission:restaurant.dashboard.view')
            ->name('dashboard');
        Route::get('/profile', [RestaurantDashboardController::class, 'profile'])
            ->middleware('permission:restaurant.dashboard.view')
            ->name('profile.show');
        Route::patch('/profile', [RestaurantDashboardController::class, 'updateProfile'])
            ->middleware('permission:restaurant.profile.manage')
            ->name('profile.update');
        Route::post('/profile/media', [RestaurantDashboardController::class, 'uploadBrandingMedia'])
            ->middleware('permission:restaurant.profile.manage')
            ->name('profile.media');
        Route::get('/settings', [RestaurantDashboardController::class, 'settings'])
            ->middleware('permission:restaurant.dashboard.view')
            ->name('settings.show');
        Route::patch('/settings', [RestaurantDashboardController::class, 'updateSettings'])
            ->middleware('permission:restaurant.settings.manage')
            ->name('settings.update');

        // Phase 3: Staff & Role-Based Permissions
        Route::get('/staff', [RestaurantStaffController::class, 'index'])
            ->middleware('permission:restaurant.staff.manage')
            ->name('staff.index');
        Route::get('/staff/roles', [RestaurantStaffController::class, 'roles'])
            ->middleware('permission:restaurant.staff.manage')
            ->name('staff.roles');
        Route::post('/staff', [RestaurantStaffController::class, 'store'])
            ->middleware(['tenant.operational', 'permission:restaurant.staff.manage'])
            ->name('staff.store');
        Route::patch('/staff/{membership}', [RestaurantStaffController::class, 'update'])
            ->middleware('permission:restaurant.staff.manage')
            ->name('staff.update');
        Route::delete('/staff/{membership}', [RestaurantStaffController::class, 'destroy'])
            ->middleware('permission:restaurant.staff.manage')
            ->name('staff.destroy');

        // Phase 3: Catalog (Categories, Products, Images, Variations, Extras)
        Route::get('/categories', [RestaurantCatalogController::class, 'categories'])
            ->middleware('permission:catalog.manage')
            ->name('categories.index');
        Route::post('/categories', [RestaurantCatalogController::class, 'storeCategory'])
            ->middleware(['tenant.operational', 'permission:catalog.manage'])
            ->name('categories.store');
        Route::patch('/categories/{category}', [RestaurantCatalogController::class, 'updateCategory'])
            ->middleware('permission:catalog.manage')
            ->name('categories.update');
        Route::delete('/categories/{category}', [RestaurantCatalogController::class, 'deleteCategory'])
            ->middleware('permission:catalog.manage')
            ->name('categories.destroy');

        Route::get('/products', [RestaurantCatalogController::class, 'products'])
            ->middleware('permission:catalog.manage')
            ->name('products.index');
        Route::post('/products', [RestaurantCatalogController::class, 'storeProduct'])
            ->middleware(['tenant.operational', 'permission:catalog.manage'])
            ->name('products.store');
        Route::get('/products/{product}', [RestaurantCatalogController::class, 'showProduct'])
            ->middleware('permission:catalog.manage')
            ->name('products.show');
        Route::patch('/products/{product}', [RestaurantCatalogController::class, 'updateProduct'])
            ->middleware('permission:catalog.manage')
            ->name('products.update');
        Route::patch('/products/{product}/availability', [RestaurantCatalogController::class, 'toggleAvailability'])
            ->middleware('permission:catalog.manage')
            ->name('products.availability');
        Route::delete('/products/{product}', [RestaurantCatalogController::class, 'deleteProduct'])
            ->middleware('permission:catalog.manage')
            ->name('products.destroy');

        Route::post('/products/{product}/images', [RestaurantCatalogController::class, 'uploadImage'])
            ->middleware(['tenant.operational', 'permission:catalog.manage'])
            ->name('products.images.store');
        Route::patch('/products/{product}/images/{image}/primary', [RestaurantCatalogController::class, 'setPrimaryImage'])
            ->middleware('permission:catalog.manage')
            ->name('products.images.primary');
        Route::delete('/products/{product}/images/{image}', [RestaurantCatalogController::class, 'deleteImage'])
            ->middleware('permission:catalog.manage')
            ->name('products.images.destroy');
        Route::post('/products/{product}/model-3d', [RestaurantCatalogController::class, 'uploadModel3d'])
            ->middleware(['tenant.operational', 'permission:catalog.manage'])
            ->name('products.model-3d.store');
        Route::delete('/products/{product}/model-3d', [RestaurantCatalogController::class, 'deleteModel3d'])
            ->middleware('permission:catalog.manage')
            ->name('products.model-3d.destroy');

        Route::post('/products/{product}/variations', [RestaurantCatalogController::class, 'storeVariation'])
            ->middleware(['tenant.operational', 'permission:catalog.manage'])
            ->name('products.variations.store');
        Route::patch('/products/{product}/variations/{variation}', [RestaurantCatalogController::class, 'updateVariation'])
            ->middleware('permission:catalog.manage')
            ->name('products.variations.update');
        Route::delete('/products/{product}/variations/{variation}', [RestaurantCatalogController::class, 'deleteVariation'])
            ->middleware('permission:catalog.manage')
            ->name('products.variations.destroy');

        Route::post('/products/{product}/extras', [RestaurantCatalogController::class, 'storeExtra'])
            ->middleware(['tenant.operational', 'permission:catalog.manage'])
            ->name('products.extras.store');
        Route::patch('/products/{product}/extras/{extra}', [RestaurantCatalogController::class, 'updateExtra'])
            ->middleware('permission:catalog.manage')
            ->name('products.extras.update');
        Route::delete('/products/{product}/extras/{extra}', [RestaurantCatalogController::class, 'deleteExtra'])
            ->middleware('permission:catalog.manage')
            ->name('products.extras.destroy');

        // Phase 5: Floor Tables, Dynamic QR Codes & Orders Lifecycle
        Route::get('/tables', [RestaurantTableController::class, 'index'])
            ->name('tables.index');
        Route::post('/tables', [RestaurantTableController::class, 'store'])
            ->middleware('tenant.operational')
            ->name('tables.store');
        Route::patch('/tables/{table}', [RestaurantTableController::class, 'update'])
            ->name('tables.update');
        Route::delete('/tables/{table}', [RestaurantTableController::class, 'destroy'])
            ->name('tables.destroy');

        Route::get('/qr-codes', [RestaurantQrCodeController::class, 'index'])
            ->name('qr-codes.index');
        Route::post('/qr-codes', [RestaurantQrCodeController::class, 'store'])
            ->middleware('tenant.operational')
            ->name('qr-codes.store');
        Route::post('/qr-codes/{qrCode}/regenerate', [RestaurantQrCodeController::class, 'regenerate'])
            ->middleware('tenant.operational')
            ->name('qr-codes.regenerate');
        Route::post('/qr-codes/{qrCode}/revoke', [RestaurantQrCodeController::class, 'revoke'])
            ->name('qr-codes.revoke');
        Route::get('/qr-codes/{qrCode}/download', [RestaurantQrCodeController::class, 'download'])
            ->name('qr-codes.download');

        Route::get('/orders', [RestaurantOrderController::class, 'index'])
            ->name('orders.index');
        Route::get('/orders/{order}', [RestaurantOrderController::class, 'show'])
            ->name('orders.show');
        Route::patch('/orders/{order}/status', [RestaurantOrderController::class, 'updateStatus'])
            ->middleware('tenant.operational')
            ->name('orders.status');

        // Phase 6: RestoFlow Kitchen Display System (KDS) & Kitchen Stations
        Route::prefix('kitchen')->name('kitchen.')->group(function (): void {
            Route::get('/board', [KitchenController::class, 'board'])->name('board');
            Route::get('/statistics', [KitchenController::class, 'statistics'])->name('statistics');
            Route::get('/metrics', [KitchenController::class, 'metrics'])->name('metrics');

            Route::get('/stations', [KitchenController::class, 'stations'])->name('stations.index');
            Route::post('/stations', [KitchenController::class, 'storeStation'])
                ->middleware('tenant.operational')
                ->name('stations.store');
            Route::match(['put', 'patch'], '/stations/{station}', [KitchenController::class, 'updateStation'])
                ->name('stations.update');
            Route::delete('/stations/{station}', [KitchenController::class, 'destroyStation'])
                ->name('stations.destroy');
            Route::put('/stations/{station}/assignments', [KitchenController::class, 'assignStationItems'])
                ->name('stations.assignments');

            Route::post('/orders/{order}/confirm', [KitchenController::class, 'confirmOrder'])
                ->middleware('tenant.operational')
                ->name('orders.confirm');
            Route::post('/orders/{order}/start', [KitchenController::class, 'startOrder'])
                ->middleware('tenant.operational')
                ->name('orders.start');
            Route::post('/orders/{order}/ready', [KitchenController::class, 'readyOrder'])
                ->middleware('tenant.operational')
                ->name('orders.ready');
            Route::post('/orders/{order}/deliver', [KitchenController::class, 'deliverOrder'])
                ->middleware('tenant.operational')
                ->name('orders.deliver');
            Route::post('/orders/{order}/cancel', [KitchenController::class, 'cancelOrder'])
                ->middleware('tenant.operational')
                ->name('orders.cancel');

            Route::post('/items/{item}/start', [KitchenController::class, 'startItem'])
                ->middleware('tenant.operational')
                ->name('items.start');
            Route::post('/items/{item}/complete', [KitchenController::class, 'completeItem'])
                ->middleware('tenant.operational')
                ->name('items.complete');
            Route::post('/items/{item}/reopen', [KitchenController::class, 'reopenItem'])
                ->middleware('tenant.operational')
                ->name('items.reopen');
        });

        // Phase 7: RestoFlow POS, Payments, Cash Registers & Refunds
        Route::prefix('pos')->name('pos.')->group(function (): void {
            Route::get('/catalog', [PosTerminalController::class, 'catalog'])->name('catalog');
            Route::get('/customers', [PosTerminalController::class, 'customers'])->name('customers.index');
            Route::post('/customers', [PosTerminalController::class, 'storeCustomer'])
                ->middleware('tenant.operational')
                ->name('customers.store');
            Route::get('/tables', [PosTerminalController::class, 'tables'])->name('tables');
            Route::post('/preview', [PosTerminalController::class, 'preview'])->name('preview');
            Route::post('/checkout', [PosTerminalController::class, 'checkout'])
                ->middleware('tenant.operational')
                ->name('checkout');

            Route::get('/held-carts', [PosTerminalController::class, 'heldCarts'])->name('held-carts.index');
            Route::post('/held-carts', [PosTerminalController::class, 'holdCart'])
                ->middleware('tenant.operational')
                ->name('held-carts.store');
            Route::delete('/held-carts/{heldCart}', [PosTerminalController::class, 'releaseHeldCart'])
                ->name('held-carts.destroy');

            Route::get('/orders', [PosTerminalController::class, 'orders'])->name('orders.index');
            Route::get('/orders/{order}', [PosTerminalController::class, 'showOrder'])->name('orders.show');
            Route::post('/orders/{order}/payments', [PosTerminalController::class, 'collectPayment'])
                ->middleware('tenant.operational')
                ->name('orders.payments.store');
            Route::post('/orders/{order}/refunds', [PosRefundAndReportController::class, 'store'])
                ->middleware('tenant.operational')
                ->name('orders.refunds.store');

            Route::get('/refunds', [PosRefundAndReportController::class, 'index'])->name('refunds.index');
            Route::post('/refunds/{refund}/approve', [PosRefundAndReportController::class, 'approve'])
                ->middleware('tenant.operational')
                ->name('refunds.approve');

            Route::get('/registers', [PosRegisterController::class, 'index'])->name('registers.index');
            Route::post('/registers', [PosRegisterController::class, 'store'])
                ->middleware('tenant.operational')
                ->name('registers.store');
            Route::post('/registers/{register}/open', [PosRegisterController::class, 'open'])
                ->middleware('tenant.operational')
                ->name('registers.open');
            Route::post('/registers/{register}/close', [PosRegisterController::class, 'close'])
                ->middleware('tenant.operational')
                ->name('registers.close');

            Route::get('/register-sessions', [PosRegisterController::class, 'sessions'])->name('sessions.index');
            Route::post('/register-sessions/{session}/cash-in', [PosRegisterController::class, 'cashIn'])
                ->middleware('tenant.operational')
                ->name('sessions.cash-in');
            Route::post('/register-sessions/{session}/cash-out', [PosRegisterController::class, 'cashOut'])
                ->middleware('tenant.operational')
                ->name('sessions.cash-out');
            Route::get('/register-sessions/{session}/report', [PosRegisterController::class, 'report'])->name('sessions.report');

            Route::get('/reports/daily', [PosRefundAndReportController::class, 'dailyReport'])->name('reports.daily');
        });

        // Phase 8: Domain A — Immutable Customer Invoices & Corrective Credit Notes (No PUT/PATCH/DELETE)
        Route::prefix('invoices')->name('invoices.')->group(function (): void {
            Route::get('/', [RestaurantInvoiceController::class, 'index'])->name('index');
            Route::post('/issue', [RestaurantInvoiceController::class, 'issue'])
                ->middleware('tenant.operational')
                ->name('issue');
            Route::get('/{invoice}', [RestaurantInvoiceController::class, 'show'])->name('show');
            Route::get('/{invoice}/pdf', [RestaurantInvoiceController::class, 'pdf'])->name('pdf');
            Route::get('/{invoice}/receipt', [RestaurantInvoiceController::class, 'receipt'])->name('receipt');
            Route::get('/{invoice}/credit-notes', [RestaurantInvoiceController::class, 'listCreditNotes'])->name('credit-notes.index');
            Route::post('/{invoice}/credit-notes', [RestaurantInvoiceController::class, 'storeCreditNote'])
                ->middleware('tenant.operational')
                ->name('credit-notes.store');
        });
        Route::post('/credit-notes/{creditNote}/approve', [RestaurantInvoiceController::class, 'approveCreditNote'])
            ->middleware('tenant.operational')
            ->name('credit-notes.approve');
        Route::get('/credit-notes/{creditNote}/pdf', [RestaurantInvoiceController::class, 'creditNotePdf'])
            ->name('credit-notes.pdf');

        // Phase 10: Large Display / 4K TV Signage & Executive Analytics
        Route::prefix('signage')->name('signage.')->group(function (): void {
            Route::get('/screens', [RestaurantSignageController::class, 'index'])->name('screens.index');
            Route::post('/screens', [RestaurantSignageController::class, 'store'])
                ->middleware('tenant.operational')
                ->name('screens.store');
            Route::patch('/screens/{screen}', [RestaurantSignageController::class, 'update'])->name('screens.update');
            Route::post('/screens/{screen}/rotate-token', [RestaurantSignageController::class, 'rotateToken'])->name('screens.rotate-token');
            Route::post('/screens/{screen}/slides', [RestaurantSignageController::class, 'storeSlide'])
                ->middleware('tenant.operational')
                ->name('slides.store');
            Route::delete('/screens/{screen}/slides/{slide}', [RestaurantSignageController::class, 'destroySlide'])->name('slides.destroy');
            Route::delete('/screens/{screen}', [RestaurantSignageController::class, 'destroy'])->name('screens.destroy');
        });
        Route::get('/analytics/overview', [RestaurantAnalyticsController::class, 'overview'])->name('analytics.overview');

        // Phase 3: Discounts & Coupons
        Route::get('/discounts', [RestaurantDiscountController::class, 'index'])
            ->middleware('permission:discounts.manage')
            ->name('discounts.index');
        Route::post('/discounts', [RestaurantDiscountController::class, 'store'])
            ->middleware(['tenant.operational', 'permission:discounts.manage'])
            ->name('discounts.store');
        Route::patch('/discounts/{discount}', [RestaurantDiscountController::class, 'update'])
            ->middleware('permission:discounts.manage')
            ->name('discounts.update');
        Route::delete('/discounts/{discount}', [RestaurantDiscountController::class, 'destroy'])
            ->middleware('permission:discounts.manage')
            ->name('discounts.destroy');

        // Phase 3: Tenant-Scoped Read-Only Audit Logs
        Route::get('/audit-logs', [RestaurantAuditController::class, 'index'])
            ->middleware('permission:restaurant.audit.view')
            ->name('audit-logs.index');

        // Phase 3: Subscription Details, Manual Payment Submission & Support Tickets
        Route::get('/subscription', [RestaurantBillingSupportController::class, 'subscription'])
            ->middleware('permission:subscription.view')
            ->name('subscription.show');
        Route::post('/subscription/payments', [RestaurantBillingSupportController::class, 'submitPayment'])
            ->middleware('permission:subscription.manage')
            ->name('subscription.payments.store');

        Route::get('/support/tickets', [RestaurantBillingSupportController::class, 'tickets'])
            ->middleware('permission:support.manage')
            ->name('support.tickets.index');
        Route::post('/support/tickets', [RestaurantBillingSupportController::class, 'storeTicket'])
            ->middleware('permission:support.manage')
            ->name('support.tickets.store');
        Route::post('/support/tickets/{supportTicket}/reply', [RestaurantBillingSupportController::class, 'replyTicket'])
            ->middleware('permission:support.manage')
            ->name('support.tickets.reply');
    });
