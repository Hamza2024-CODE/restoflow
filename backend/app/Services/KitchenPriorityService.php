<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use Carbon\CarbonImmutable;

/**
 * Authoritative server-side calculation for KDS priority levels, priority scores,
 * expected/elapsed preparation durations, and delay detection.
 */
class KitchenPriorityService
{
    /**
     * Evaluates priority and timing telemetry against the authoritative server clock.
     *
     * @return array{
     *     priority: string,
     *     priority_score: int,
     *     priority_reason: string,
     *     expected_prep_minutes: int,
     *     elapsed_waiting_seconds: int,
     *     prep_elapsed_seconds: int,
     *     delay_minutes: int,
     *     is_delayed: bool
     * }
     */
    public function evaluateOrder(Order $order, ?CarbonImmutable $referenceNow = null): array
    {
        $now = $referenceNow ?? CarbonImmutable::now();
        $receivedAt = CarbonImmutable::instance($order->kitchen_received_at ?? $order->created_at ?? $now);

        $frozenAt = match ($order->status) {
            OrderStatus::READY => $order->ready_at ? CarbonImmutable::instance($order->ready_at) : $now,
            OrderStatus::COMPLETED => $order->completed_at
                ? CarbonImmutable::instance($order->completed_at)
                : ($order->ready_at ? CarbonImmutable::instance($order->ready_at) : $now),
            OrderStatus::CANCELLED, OrderStatus::REJECTED => $order->cancelled_at
                ? CarbonImmutable::instance($order->cancelled_at)
                : $now,
            default => $now,
        };

        $expectedMinutes = max(1, (int) ($order->estimated_prep_minutes ?? 15));
        $expectedSeconds = $expectedMinutes * 60;

        $elapsedWaitingSeconds = max(0, (int) $receivedAt->diffInSeconds($frozenAt, false));
        $prepElapsedSeconds = $order->preparing_at
            ? max(0, (int) CarbonImmutable::instance($order->preparing_at)->diffInSeconds($frozenAt, false))
            : 0;

        $isDelayed = $elapsedWaitingSeconds > $expectedSeconds;
        $delaySeconds = $isDelayed ? ($elapsedWaitingSeconds - $expectedSeconds) : 0;
        $delayMinutes = $isDelayed ? (int) ceil($delaySeconds / 60) : 0;

        $manualPriority = mb_strtolower((string) ($order->priority ?: 'normal'));
        $ageMinutes = (int) floor($elapsedWaitingSeconds / 60);
        $dineInBoost = $order->order_type === OrderType::DINE_IN ? 15 : 0;

        if ($manualPriority === 'urgent') {
            $level = 'urgent';
            $score = 400 + ($delayMinutes * 10) + $dineInBoost;
            $reason = 'manual_urgent';
        } elseif ($delayMinutes >= 5 || $elapsedWaitingSeconds >= (int) round($expectedSeconds * 1.15)) {
            $level = 'urgent';
            $score = 300 + ($delayMinutes * 10) + $dineInBoost;
            $reason = 'overdue_critical';
        } elseif ($manualPriority === 'high' || $isDelayed || $elapsedWaitingSeconds >= (int) round($expectedSeconds * 0.70)) {
            $level = 'high';
            $score = 200 + $ageMinutes + $dineInBoost;
            $reason = $isDelayed ? 'delayed' : ($manualPriority === 'high' ? 'manual_high' : 'approaching_sla');
        } else {
            $level = 'normal';
            $score = 100 + $ageMinutes + $dineInBoost;
            $reason = 'standard';
        }

        return [
            'priority' => $level,
            'priority_score' => min(65000, $score),
            'priority_reason' => $reason,
            'expected_prep_minutes' => $expectedMinutes,
            'elapsed_waiting_seconds' => $elapsedWaitingSeconds,
            'prep_elapsed_seconds' => $prepElapsedSeconds,
            'delay_minutes' => $delayMinutes,
            'is_delayed' => $isDelayed,
        ];
    }

    /**
     * Persists updated server-side delay and priority score markers without overwriting manual 'urgent'.
     */
    public function syncOrderMetrics(Order $order, ?CarbonImmutable $referenceNow = null): Order
    {
        $eval = $this->evaluateOrder($order, $referenceNow);

        $order->forceFill([
            'priority' => $order->priority === 'urgent' ? 'urgent' : $eval['priority'],
            'priority_score' => $eval['priority_score'],
            'priority_reason' => $eval['priority_reason'],
            'delay_minutes' => $eval['delay_minutes'],
            'is_delayed' => $eval['is_delayed'],
        ])->save();

        return $order;
    }
}
