<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\Discount;
use App\Models\Invoice;
use App\Models\KitchenStation;
use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlatformInvoice;
use App\Models\PosRefund;
use App\Models\Product;
use App\Models\QrCode;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\RestaurantTable;
use App\Models\SignageScreen;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Policies\AuditLogPolicy;
use App\Policies\CashRegisterPolicy;
use App\Policies\CashRegisterSessionPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\CreditNotePolicy;
use App\Policies\DiscountPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\KitchenStationPolicy;
use App\Policies\MenuPolicy;
use App\Policies\OrderItemPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PlatformInvoicePolicy;
use App\Policies\PosRefundPolicy;
use App\Policies\ProductPolicy;
use App\Policies\QrCodePolicy;
use App\Policies\RestaurantMembershipPolicy;
use App\Policies\RestaurantPolicy;
use App\Policies\RestaurantTablePolicy;
use App\Policies\SignageScreenPolicy;
use App\Policies\SubscriptionPolicy;
use App\Policies\SupportTicketPolicy;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class, fn () => new TenantContext);
    }

    public function boot(): void
    {
        Gate::policy(Restaurant::class, RestaurantPolicy::class);
        Gate::policy(Menu::class, MenuPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Discount::class, DiscountPolicy::class);
        Gate::policy(RestaurantMembership::class, RestaurantMembershipPolicy::class);
        Gate::policy(SupportTicket::class, SupportTicketPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(RestaurantTable::class, RestaurantTablePolicy::class);
        Gate::policy(QrCode::class, QrCodePolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(OrderItem::class, OrderItemPolicy::class);
        Gate::policy(KitchenStation::class, KitchenStationPolicy::class);
        Gate::policy(CashRegister::class, CashRegisterPolicy::class);
        Gate::policy(CashRegisterSession::class, CashRegisterSessionPolicy::class);
        Gate::policy(PosRefund::class, PosRefundPolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(CreditNote::class, CreditNotePolicy::class);
        Gate::policy(PlatformInvoice::class, PlatformInvoicePolicy::class);
        Gate::policy(Subscription::class, SubscriptionPolicy::class);
        Gate::policy(SignageScreen::class, SignageScreenPolicy::class);

        RateLimiter::for('auth-login', function (Request $request) {
            $email = mb_strtolower((string) $request->input('email', ''));

            return [
                Limit::perMinute(10)->by($request->ip()),
                Limit::perMinute(6)->by($email.'|'.$request->ip()),
            ];
        });

        RateLimiter::for('mfa-verify', function (Request $request) {
            $key = ($request->user()?->id ?? 'guest').'|'.$request->ip();

            return Limit::perMinute(6)->by($key);
        });

        RateLimiter::for('api-v1', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('public-qr', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });

        RateLimiter::for('public-order', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });
    }
}
