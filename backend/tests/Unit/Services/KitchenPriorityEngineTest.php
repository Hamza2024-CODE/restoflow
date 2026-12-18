<?php

namespace Tests\Unit\Services;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Services\KitchenPriorityService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class KitchenPriorityEngineTest extends TestCase
{
    private KitchenPriorityService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new KitchenPriorityService;
    }

    private function makeOrder(array $overrides = []): Order
    {
        $now = CarbonImmutable::parse('2026-12-18T12:00:00Z');
        $order = new Order;
        $order->forceFill(array_merge([
            'order_type' => OrderType::DINE_IN,
            'status' => OrderStatus::PENDING,
            'priority' => 'normal',
            'estimated_prep_minutes' => 15,
            'kitchen_received_at' => $now,
            'created_at' => $now,
        ], $overrides));

        return $order;
    }

    public function test_fresh_order_starts_normal_with_dine_in_boost(): void
    {
        $now = CarbonImmutable::parse('2026-12-18T12:02:00Z');
        $dineIn = $this->makeOrder([
            'kitchen_received_at' => $now->subMinutes(2),
            'order_type' => OrderType::DINE_IN,
        ]);
        $takeaway = $this->makeOrder([
            'kitchen_received_at' => $now->subMinutes(2),
            'order_type' => OrderType::TAKEAWAY,
        ]);

        $dineInEval = $this->service->evaluateOrder($dineIn, $now);
        $takeawayEval = $this->service->evaluateOrder($takeaway, $now);

        $this->assertSame('normal', $dineInEval['priority']);
        $this->assertSame('standard', $dineInEval['priority_reason']);
        $this->assertFalse($dineInEval['is_delayed']);
        $this->assertGreaterThan($takeawayEval['priority_score'], $dineInEval['priority_score']);
    }

    public function test_order_escalates_to_high_near_sla_and_delayed_and_urgent_when_overdue(): void
    {
        $received = CarbonImmutable::parse('2026-12-18T12:00:00Z');
        $order = $this->makeOrder([
            'kitchen_received_at' => $received,
            'estimated_prep_minutes' => 10,
        ]);

        // At 75% of 10m = 7.5m -> high (approaching_sla)
        $nearSla = $this->service->evaluateOrder($order, $received->addMinutes(8));
        $this->assertSame('high', $nearSla['priority']);
        $this->assertSame('approaching_sla', $nearSla['priority_reason']);
        $this->assertFalse($nearSla['is_delayed']);

        // At 11m (1m delayed, < 15% overdue & < 5m) -> high (delayed)
        $delayed = $this->service->evaluateOrder($order, $received->addMinutes(11));
        $this->assertSame('high', $delayed['priority']);
        $this->assertSame('delayed', $delayed['priority_reason']);
        $this->assertTrue($delayed['is_delayed']);
        $this->assertSame(1, $delayed['delay_minutes']);

        // At 16m (6m delayed >= 5m) -> urgent (overdue_critical)
        $critical = $this->service->evaluateOrder($order, $received->addMinutes(16));
        $this->assertSame('urgent', $critical['priority']);
        $this->assertSame('overdue_critical', $critical['priority_reason']);
        $this->assertTrue($critical['is_delayed']);
        $this->assertSame(6, $critical['delay_minutes']);
    }

    public function test_manual_urgent_takes_precedence_and_ready_freezes_elapsed_clock(): void
    {
        $received = CarbonImmutable::parse('2026-12-18T12:00:00Z');
        $order = $this->makeOrder([
            'priority' => 'urgent',
            'status' => OrderStatus::READY,
            'estimated_prep_minutes' => 10,
            'kitchen_received_at' => $received,
            'preparing_at' => $received->addMinutes(2),
            'ready_at' => $received->addMinutes(8),
        ]);

        // Even 2 hours later, ready order clock remains frozen at 8 minutes (not delayed)
        $eval = $this->service->evaluateOrder($order, $received->addHours(2));

        $this->assertSame('urgent', $eval['priority']);
        $this->assertSame('manual_urgent', $eval['priority_reason']);
        $this->assertSame(480, $eval['elapsed_waiting_seconds']);
        $this->assertSame(360, $eval['prep_elapsed_seconds']);
        $this->assertFalse($eval['is_delayed']);
        $this->assertSame(0, $eval['delay_minutes']);
    }
}
