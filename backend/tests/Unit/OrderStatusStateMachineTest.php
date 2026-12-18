<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use App\Enums\SupportedLocale;
use App\Support\CurrencyFormatter;
use PHPUnit\Framework\TestCase;

class OrderStatusStateMachineTest extends TestCase
{
    public function test_valid_order_status_transitions_are_allowed(): void
    {
        $this->assertTrue(OrderStatus::PENDING->canTransitionTo(OrderStatus::ACCEPTED));
        $this->assertTrue(OrderStatus::PENDING->canTransitionTo(OrderStatus::REJECTED));
        $this->assertTrue(OrderStatus::ACCEPTED->canTransitionTo(OrderStatus::PREPARING));
        $this->assertTrue(OrderStatus::PREPARING->canTransitionTo(OrderStatus::READY));
        $this->assertTrue(OrderStatus::READY->canTransitionTo(OrderStatus::COMPLETED));
    }

    public function test_invalid_or_terminal_order_status_transitions_are_rejected(): void
    {
        $this->assertFalse(OrderStatus::PENDING->canTransitionTo(OrderStatus::COMPLETED));
        $this->assertFalse(OrderStatus::PENDING->canTransitionTo(OrderStatus::READY));
        $this->assertFalse(OrderStatus::COMPLETED->canTransitionTo(OrderStatus::PENDING));
        $this->assertFalse(OrderStatus::REJECTED->canTransitionTo(OrderStatus::ACCEPTED));
        $this->assertFalse(OrderStatus::CANCELLED->canTransitionTo(OrderStatus::PREPARING));
    }

    public function test_supported_locales_resolve_correct_direction(): void
    {
        $this->assertSame('rtl', SupportedLocale::AR->direction());
        $this->assertSame('ltr', SupportedLocale::FR->direction());
        $this->assertSame('ltr', SupportedLocale::EN->direction());
    }

    public function test_currency_formatter_handles_integer_minor_units(): void
    {
        $formatted = CurrencyFormatter::formatMinor(790000, 'DZD', 2, 'en');
        $this->assertStringContainsString('7,900', $formatted);
    }
}
