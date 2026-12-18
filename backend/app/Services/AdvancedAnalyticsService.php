<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\QrScanLog;
use App\Models\Restaurant;
use Carbon\CarbonImmutable;

/**
 * Phase 10 Multi-Tenant Executive Analytics & Performance Engine.
 * Works identically on SQLite (tests/local) and MySQL 8 (production) using integer minor units.
 */
class AdvancedAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(Restaurant $restaurant, string $range = '30d'): array
    {
        $days = match ($range) {
            'today', '1d' => 1,
            '7d' => 7,
            '90d' => 90,
            default => 30,
        };

        $since = CarbonImmutable::now()->subDays($days - 1)->startOfDay();

        $orders = Order::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('created_at', '>=', $since)
            ->get([
                'id',
                'order_type',
                'source',
                'status',
                'subtotal_minor',
                'discount_minor',
                'tax_minor',
                'service_charge_minor',
                'total_minor',
                'paid_minor',
                'refunded_minor',
                'is_delayed',
                'kitchen_received_at',
                'ready_at',
                'created_at',
            ]);

        $nonCancelled = $orders->filter(fn (Order $o) => ! in_array($o->status, [OrderStatus::CANCELLED, OrderStatus::REJECTED], true));
        $grossMinor = (int) $nonCancelled->sum('total_minor');
        $discountsMinor = (int) $nonCancelled->sum('discount_minor');
        $taxMinor = (int) $nonCancelled->sum('tax_minor');
        $refundsMinor = (int) PosRefund::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', 'completed')
            ->where('created_at', '>=', $since)
            ->sum('amount_minor');

        $netMinor = max(0, $grossMinor - $refundsMinor);
        $orderCount = $nonCancelled->count();
        $avgTicketMinor = $orderCount > 0 ? intdiv($grossMinor, $orderCount) : 0;

        $byChannel = $nonCancelled->groupBy(fn (Order $o) => ($o->source ?: 'qr').'_'.($o->order_type?->value ?? (string) $o->order_type))
            ->map(fn ($group, $key) => [
                'channel' => $key,
                'orders' => $group->count(),
                'revenue_minor' => (int) $group->sum('total_minor'),
            ])->values()->all();

        $paymentMethods = Payment::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('created_at', '>=', $since)
            ->whereIn('status', ['paid', 'partially_refunded'])
            ->get(['method', 'amount_minor'])
            ->groupBy('method')
            ->map(fn ($group, $method) => [
                'method' => $method ?: 'cash',
                'count' => $group->count(),
                'amount_minor' => (int) $group->sum('amount_minor'),
            ])->values()->all();

        $orderIds = $nonCancelled->pluck('id')->all();
        $topProducts = [];
        if ($orderIds !== []) {
            $items = OrderItem::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereIn('order_id', $orderIds)
                ->get(['product_id', 'product_name_snapshot', 'quantity', 'line_total_minor']);

            $topProducts = $items->groupBy(fn (OrderItem $it) => (string) ($it->product_id ?: json_encode($it->product_name_snapshot)))
                ->map(function ($group) {
                    /** @var OrderItem $first */
                    $first = $group->first();

                    return [
                        'product_id' => $first->product_id,
                        'name' => $first->product_name_snapshot,
                        'quantity_sold' => (int) $group->sum('quantity'),
                        'revenue_minor' => (int) $group->sum('line_total_minor'),
                    ];
                })
                ->sortByDesc('revenue_minor')
                ->take(8)
                ->values()
                ->all();
        }

        $hourlyDistribution = array_fill(0, 24, ['hour' => 0, 'orders' => 0, 'revenue_minor' => 0]);
        for ($h = 0; $h < 24; $h++) {
            $hourlyDistribution[$h]['hour'] = $h;
        }
        foreach ($nonCancelled as $order) {
            $h = (int) $order->created_at->format('G');
            $hourlyDistribution[$h]['orders']++;
            $hourlyDistribution[$h]['revenue_minor'] += (int) $order->total_minor;
        }

        $prepDurations = $nonCancelled
            ->filter(fn (Order $o) => $o->kitchen_received_at && $o->ready_at)
            ->map(fn (Order $o) => max(0, (int) $o->kitchen_received_at->diffInMinutes($o->ready_at)));
        $avgPrepMinutes = $prepDurations->isNotEmpty() ? round($prepDurations->avg(), 1) : 0.0;
        $delayedCount = $nonCancelled->where('is_delayed', true)->count();

        $qrScans = QrScanLog::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('scanned_at', '>=', $since)
            ->count();

        $qrOrders = $nonCancelled->where('source', '!=', 'pos')->count();
        $qrConversionPct = $qrScans > 0 ? round(min(100, ($qrOrders / $qrScans) * 100), 1) : 0.0;

        return [
            'range' => $range,
            'since' => $since->toIso8601String(),
            'currency_code' => $restaurant->currency_code ?: 'DZD',
            'currency_minor_unit' => (int) ($restaurant->currency_minor_unit ?: 2),
            'kpis' => [
                'gross_revenue_minor' => $grossMinor,
                'net_revenue_minor' => $netMinor,
                'discounts_minor' => $discountsMinor,
                'tax_minor' => $taxMinor,
                'refunds_minor' => $refundsMinor,
                'orders_count' => $orderCount,
                'average_ticket_minor' => $avgTicketMinor,
                'avg_kitchen_prep_minutes' => $avgPrepMinutes,
                'delayed_orders_count' => $delayedCount,
                'qr_scans_count' => $qrScans,
                'qr_conversion_pct' => $qrConversionPct,
            ],
            'channels' => $byChannel,
            'payment_methods' => $paymentMethods,
            'top_products' => $topProducts,
            'hourly_distribution' => array_values($hourlyDistribution),
        ];
    }
}
