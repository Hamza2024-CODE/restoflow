<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterTransaction;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\Restaurant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Tenant-scoped POS sales reporting & shift reconciliation analytics.
 * Explicitly separates Gross Sales, Discounts, Refunds, Tax Totals, and Net Sales
 * (never reports revenue as profit in the absence of ingredient/COGS ledgers).
 */
class PosReportService
{
    /**
     * @return array<string, mixed>
     */
    public function dailySummary(Restaurant $restaurant, ?string $date = null): array
    {
        $targetDate = $date ? CarbonImmutable::parse($date)->startOfDay() : CarbonImmutable::today();
        $from = $targetDate->startOfDay();
        $to = $targetDate->endOfDay();

        $ordersBase = Order::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->whereBetween('created_at', [$from, $to])
            ->whereNotIn('status', [OrderStatus::CANCELLED->value, OrderStatus::REJECTED->value]);

        $orderTotals = (clone $ordersBase)
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('COALESCE(SUM(subtotal_minor), 0) as gross_sales_minor')
            ->selectRaw('COALESCE(SUM(discount_minor), 0) as discounts_minor')
            ->selectRaw('COALESCE(SUM(tax_minor), 0) as tax_total_minor')
            ->selectRaw('COALESCE(SUM(service_charge_minor), 0) as service_charge_total_minor')
            ->selectRaw('COALESCE(SUM(total_minor), 0) as billed_total_minor')
            ->selectRaw('COALESCE(SUM(paid_minor), 0) as collected_minor')
            ->first();

        $refundTotalMinor = (int) PosRefund::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', 'completed')
            ->whereBetween('processed_at', [$from, $to])
            ->sum('amount_minor');

        $taxReversedMinor = (int) PosRefund::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', 'completed')
            ->whereBetween('processed_at', [$from, $to])
            ->sum('tax_reversed_minor');

        $grossSalesMinor = (int) ($orderTotals->gross_sales_minor ?? 0);
        $discountsMinor = (int) ($orderTotals->discounts_minor ?? 0);
        $billedTotalMinor = (int) ($orderTotals->billed_total_minor ?? 0);
        $netSalesMinor = max(0, $billedTotalMinor - $refundTotalMinor);
        $netTaxMinor = max(0, ((int) ($orderTotals->tax_total_minor ?? 0)) - $taxReversedMinor);

        $salesByPaymentMethod = Payment::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->whereBetween('paid_at', [$from, $to])
            ->select('method', DB::raw('COUNT(*) as payments_count'), DB::raw('COALESCE(SUM(amount_minor), 0) as gross_captured_minor'), DB::raw('COALESCE(SUM(refunded_minor), 0) as refunded_minor'))
            ->groupBy('method')
            ->get()
            ->map(fn ($row) => [
                'method' => $row->method,
                'payments_count' => (int) $row->payments_count,
                'gross_captured_minor' => (int) $row->gross_captured_minor,
                'refunded_minor' => (int) $row->refunded_minor,
                'net_minor' => max(0, (int) $row->gross_captured_minor - (int) $row->refunded_minor),
            ])->values()->all();

        $salesByCashier = Order::withoutGlobalScopes()
            ->leftJoin('users', 'users.id', '=', 'orders.cashier_id')
            ->where('orders.restaurant_id', $restaurant->id)
            ->whereNotNull('orders.cashier_id')
            ->whereBetween('orders.created_at', [$from, $to])
            ->whereNotIn('orders.status', [OrderStatus::CANCELLED->value, OrderStatus::REJECTED->value])
            ->select(
                'orders.cashier_id',
                DB::raw("COALESCE(users.name, 'POS Cashier') as cashier_name"),
                DB::raw('COUNT(*) as orders_count'),
                DB::raw('COALESCE(SUM(orders.total_minor), 0) as gross_billed_minor'),
                DB::raw('COALESCE(SUM(orders.refunded_minor), 0) as refunded_minor')
            )
            ->groupBy('orders.cashier_id', 'users.name')
            ->get()
            ->map(fn ($r) => [
                'cashier_id' => (int) $r->cashier_id,
                'cashier_name' => $r->cashier_name,
                'orders_count' => (int) $r->orders_count,
                'gross_billed_minor' => (int) $r->gross_billed_minor,
                'refunded_minor' => (int) $r->refunded_minor,
                'net_sales_minor' => max(0, (int) $r->gross_billed_minor - (int) $r->refunded_minor),
            ])->values()->all();

        $salesByRegister = CashRegister::withoutGlobalScopes()
            ->where('cash_registers.restaurant_id', $restaurant->id)
            ->leftJoin('orders', function ($join) use ($from, $to): void {
                $join->on('orders.cash_register_id', '=', 'cash_registers.id')
                    ->whereBetween('orders.created_at', [$from, $to])
                    ->whereNotIn('orders.status', [OrderStatus::CANCELLED->value, OrderStatus::REJECTED->value]);
            })
            ->select(
                'cash_registers.uuid as register_uuid',
                'cash_registers.code as register_code',
                'cash_registers.name as register_name',
                DB::raw('COUNT(orders.id) as orders_count'),
                DB::raw('COALESCE(SUM(orders.total_minor), 0) as billed_minor'),
                DB::raw('COALESCE(SUM(orders.refunded_minor), 0) as refunded_minor')
            )
            ->groupBy('cash_registers.uuid', 'cash_registers.code', 'cash_registers.name')
            ->get()
            ->map(fn ($r) => [
                'register_uuid' => $r->register_uuid,
                'register_code' => $r->register_code,
                'register_name' => is_string($r->register_name) ? json_decode($r->register_name, true) : $r->register_name,
                'orders_count' => (int) $r->orders_count,
                'billed_minor' => (int) $r->billed_minor,
                'refunded_minor' => (int) $r->refunded_minor,
                'net_sales_minor' => max(0, (int) $r->billed_minor - (int) $r->refunded_minor),
            ])->values()->all();

        $cashMovements = CashRegisterTransaction::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->whereBetween('occurred_at', [$from, $to])
            ->whereIn('type', ['cash_in', 'cash_out'])
            ->select('type', DB::raw('COUNT(*) as count'), DB::raw('COALESCE(SUM(amount_minor), 0) as total_minor'))
            ->groupBy('type')
            ->pluck('total_minor', 'type')
            ->all();

        return [
            'date' => $targetDate->toDateString(),
            'currency_code' => $restaurant->currency_code,
            'currency_minor_unit' => (int) $restaurant->currency_minor_unit,
            'definitions' => [
                'gross_sales' => 'Sum of item line subtotals prior to discounts, taxes, and refunds.',
                'net_sales' => 'Total billed sales minus completed refunds (gross_billed - refunds); COGS/profit not included.',
            ],
            'summary' => [
                'orders_count' => (int) ($orderTotals->orders_count ?? 0),
                'gross_sales_minor' => $grossSalesMinor,
                'discounts_minor' => $discountsMinor,
                'billed_total_minor' => $billedTotalMinor,
                'collected_minor' => (int) ($orderTotals->collected_minor ?? 0),
                'refunds_minor' => $refundTotalMinor,
                'net_sales_minor' => $netSalesMinor,
                'tax_total_minor' => $netTaxMinor,
                'service_charge_total_minor' => (int) ($orderTotals->service_charge_total_minor ?? 0),
                'cash_in_minor' => (int) ($cashMovements['cash_in'] ?? 0),
                'cash_out_minor' => (int) ($cashMovements['cash_out'] ?? 0),
            ],
            'by_payment_method' => $salesByPaymentMethod,
            'by_cashier' => $salesByCashier,
            'by_register' => $salesByRegister,
        ];
    }
}
