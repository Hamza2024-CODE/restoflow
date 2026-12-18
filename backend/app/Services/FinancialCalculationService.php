<?php

namespace App\Services;

use App\Models\Discount;
use App\Models\Product;
use App\Models\ProductExtra;
use App\Models\ProductVariation;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\User;
use App\Support\MoneyMath;
use Illuminate\Validation\ValidationException;

/**
 * Authoritative server-side financial pricing engine for RestoFlow POS.
 * All calculations execute deterministically in integer minor currency units.
 */
class FinancialCalculationService
{
    public function __construct(
        private readonly KitchenStationService $stationService,
    ) {}

    /**
     * Computes authoritative item line totals, discounts, tax-inclusive/exclusive breakdown,
     * service charges, and final total due in integer minor currency units.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function calculatePosOrder(
        Restaurant $restaurant,
        RestaurantSetting $settings,
        array $input,
        ?User $actor = null
    ): array {
        $rawItems = $input['items'] ?? [];
        if (! is_array($rawItems) || count($rawItems) === 0) {
            throw ValidationException::withMessages(['items' => ['At least one product must be added to the POS cart.']]);
        }

        $calculatedItems = [];
        $subtotalMinor = 0;
        $maxPrepMinutes = 0;

        foreach ($rawItems as $index => $rawLine) {
            $productUuid = isset($rawLine['product_uuid']) ? trim((string) $rawLine['product_uuid']) : null;
            $productId = isset($rawLine['product_id']) ? (int) $rawLine['product_id'] : 0;
            $quantity = (int) ($rawLine['quantity'] ?? 0);

            if ($quantity < 1 || $quantity > 200) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => ['Item quantity must be between 1 and 200.']]);
            }

            $productQuery = Product::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereNull('deleted_at')
                ->with(['category' => fn ($q) => $q->withoutGlobalScopes()]);

            $product = $productUuid
                ? $productQuery->where('uuid', $productUuid)->first()
                : $productQuery->find($productId);

            if (! $product || ! $product->is_available || ($product->category && ! $product->category->is_active)) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => ['Selected product is inactive, deleted, unavailable, or outside this restaurant.'],
                ]);
            }

            $unitPriceMinor = (int) $product->base_price_minor;
            $variationId = isset($rawLine['variation_id']) && $rawLine['variation_id'] !== null && $rawLine['variation_id'] !== ''
                ? (int) $rawLine['variation_id']
                : null;
            $variationNameSnapshot = null;

            if ($variationId !== null) {
                $variation = ProductVariation::withoutGlobalScopes()
                    ->where('restaurant_id', $restaurant->id)
                    ->where('product_id', $product->id)
                    ->where('is_available', true)
                    ->find($variationId);

                if (! $variation) {
                    throw ValidationException::withMessages([
                        "items.{$index}.variation_id" => ['Selected product variation is invalid or unavailable.'],
                    ]);
                }

                $unitPriceMinor = $variation->pricing_mode === 'override' && $variation->price_minor !== null
                    ? (int) $variation->price_minor
                    : max(0, (int) $product->base_price_minor + (int) ($variation->price_delta_minor ?? 0));
                $variationNameSnapshot = $variation->name;
            }

            $extrasUnitMinor = 0;
            $extrasSnapshot = [];
            $rawExtras = $rawLine['extras'] ?? [];
            if (is_array($rawExtras)) {
                $seenExtraIds = [];
                foreach ($rawExtras as $eIdx => $rawExtra) {
                    $extraId = (int) ($rawExtra['extra_id'] ?? $rawExtra['id'] ?? 0);
                    $extraQty = (int) ($rawExtra['quantity'] ?? 1);
                    if (in_array($extraId, $seenExtraIds, true)) {
                        throw ValidationException::withMessages([
                            "items.{$index}.extras.{$eIdx}.extra_id" => ['Duplicate extra selected on the same cart line.'],
                        ]);
                    }
                    $seenExtraIds[] = $extraId;

                    $extra = ProductExtra::withoutGlobalScopes()
                        ->where('restaurant_id', $restaurant->id)
                        ->where('product_id', $product->id)
                        ->where('is_available', true)
                        ->find($extraId);

                    if (! $extra) {
                        throw ValidationException::withMessages([
                            "items.{$index}.extras.{$eIdx}.extra_id" => ['Selected extra does not belong to this product or is unavailable.'],
                        ]);
                    }

                    if ($extraQty < 1 || $extraQty > max(1, (int) $extra->max_quantity)) {
                        throw ValidationException::withMessages([
                            "items.{$index}.extras.{$eIdx}.quantity" => ["Extra quantity exceeds allowed limit ({$extra->max_quantity})."],
                        ]);
                    }

                    $extrasUnitMinor += ((int) $extra->price_minor) * $extraQty;
                    $extrasSnapshot[] = [
                        'id' => $extra->id,
                        'name' => $extra->name,
                        'unit_price_minor' => (int) $extra->price_minor,
                        'quantity' => $extraQty,
                        'total_minor' => ((int) $extra->price_minor) * $extraQty,
                    ];
                }
            }

            $lineTotalMinor = ($unitPriceMinor + $extrasUnitMinor) * $quantity;
            $subtotalMinor += $lineTotalMinor;
            $maxPrepMinutes = max($maxPrepMinutes, (int) ($product->prep_time_minutes ?? 10));

            $stationInfo = $this->stationService->resolveForProduct($restaurant, $product);

            $calculatedItems[] = [
                'product_id' => $product->id,
                'product_uuid' => $product->uuid,
                'product_variation_id' => $variationId,
                'kitchen_station_id' => $stationInfo['station_id'],
                'product_name_snapshot' => $product->name,
                'variation_name_snapshot' => $variationNameSnapshot,
                'station_name_snapshot' => $stationInfo['station_name'],
                'unit_price_minor' => $unitPriceMinor,
                'extras_unit_minor' => $extrasUnitMinor,
                'quantity' => $quantity,
                'line_total_minor' => $lineTotalMinor,
                'extras_snapshot' => $extrasSnapshot,
                'notes' => isset($rawLine['notes']) ? mb_substr(trim(strip_tags((string) $rawLine['notes'])), 0, 240) : null,
            ];
        }

        // Discount evaluation (either coupon_code OR custom POS discount)
        $discountModel = null;
        $discountMinor = 0;

        $hasCoupon = ! empty($input['coupon_code']);
        $customType = isset($input['custom_discount_type']) ? trim((string) $input['custom_discount_type']) : '';
        $customValue = isset($input['custom_discount_value']) ? (int) $input['custom_discount_value'] : 0;
        $hasCustomDiscount = $customType !== '' && $customValue > 0;

        if ($hasCoupon && $hasCustomDiscount) {
            throw ValidationException::withMessages(['discount' => ['Apply either a promo coupon or a manual discount override, not both.']]);
        }

        if ($hasCoupon) {
            if ($actor && ! $actor->hasRestaurantPermission($restaurant, 'pos.discount.apply')
                && ! $actor->hasRestaurantPermission($restaurant, 'pos.discount.override')) {
                throw ValidationException::withMessages(['coupon_code' => ['You do not have permission to apply discounts on POS orders.']]);
            }

            $code = mb_strtolower(trim((string) $input['coupon_code']));
            $discountModel = Discount::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereNull('deleted_at')
                ->whereRaw('LOWER(code) = ?', [$code])
                ->first();

            if (! $discountModel || ! $discountModel->is_active) {
                throw ValidationException::withMessages(['coupon_code' => ['Coupon code is invalid or inactive.']]);
            }
            $now = now();
            if ($discountModel->starts_at && $discountModel->starts_at->isAfter($now)) {
                throw ValidationException::withMessages(['coupon_code' => ['This promotion is not active yet.']]);
            }
            if ($discountModel->ends_at && $discountModel->ends_at->isBefore($now)) {
                throw ValidationException::withMessages(['coupon_code' => ['This coupon has expired.']]);
            }
            if ($discountModel->usage_limit !== null && (int) $discountModel->used_count >= (int) $discountModel->usage_limit) {
                throw ValidationException::withMessages(['coupon_code' => ['Coupon usage limit has been reached.']]);
            }
            if ($subtotalMinor < (int) $discountModel->min_order_minor) {
                throw ValidationException::withMessages(['coupon_code' => ['Subtotal does not meet the coupon minimum amount.']]);
            }

            if ($discountModel->discount_type === 'percentage_bps') {
                $discountMinor = MoneyMath::bpsOf($subtotalMinor, (int) $discountModel->value);
                if ($discountModel->max_discount_minor !== null) {
                    $discountMinor = min($discountMinor, (int) $discountModel->max_discount_minor);
                }
            } else {
                $discountMinor = (int) $discountModel->value;
            }
            $discountMinor = min($subtotalMinor, max(0, $discountMinor));
        } elseif ($hasCustomDiscount) {
            $canApply = $actor === null || $actor->hasRestaurantPermission($restaurant, 'pos.discount.apply')
                || $actor->hasRestaurantPermission($restaurant, 'pos.discount.override');
            $canOverride = $actor === null || $actor->hasRestaurantPermission($restaurant, 'pos.discount.override');

            if (! $canApply) {
                throw ValidationException::withMessages(['custom_discount_value' => ['You do not have permission to apply POS discounts.']]);
            }

            if ($customType === 'percentage_bps') {
                if ($customValue > 10000) {
                    throw ValidationException::withMessages(['custom_discount_value' => ['Percentage discount cannot exceed 100%.']]);
                }
                $discountMinor = MoneyMath::bpsOf($subtotalMinor, $customValue);
            } elseif ($customType === 'fixed_minor') {
                $discountMinor = min($subtotalMinor, $customValue);
            } else {
                throw ValidationException::withMessages(['custom_discount_type' => ['Invalid custom discount type.']]);
            }

            $maxCashierBps = (int) ($settings->pos_max_cashier_discount_bps ?? 1000);
            $maxAllowedMinor = MoneyMath::bpsOf($subtotalMinor, $maxCashierBps);

            if ($discountMinor > $maxAllowedMinor && ! $canOverride) {
                throw ValidationException::withMessages([
                    'custom_discount_value' => ['Requested discount exceeds your cashier threshold and requires supervisor/manager override permission.'],
                ]);
            }
        }

        $taxableBase = max(0, $subtotalMinor - $discountMinor);
        $taxRateBps = max(0, (int) $settings->tax_rate_bps);
        $serviceBps = max(0, (int) $settings->service_charge_bps);
        $taxInclusive = (bool) $settings->tax_inclusive;

        if ($taxRateBps > 0) {
            if ($taxInclusive) {
                // Reverse tax out of tax-inclusive amount using exact integer arithmetic
                $netBeforeTax = MoneyMath::halfUpDiv($taxableBase * 10000, 10000 + $taxRateBps);
                $taxMinor = max(0, $taxableBase - $netBeforeTax);
                $netBaseForService = $taxableBase;
            } else {
                $taxMinor = MoneyMath::bpsOf($taxableBase, $taxRateBps);
                $netBaseForService = $taxableBase;
            }
        } else {
            $taxMinor = 0;
            $netBaseForService = $taxableBase;
        }

        $serviceChargeMinor = $serviceBps > 0
            ? MoneyMath::bpsOf($netBaseForService, $serviceBps)
            : 0;

        $totalMinor = $taxInclusive
            ? ($taxableBase + $serviceChargeMinor)
            : ($taxableBase + $taxMinor + $serviceChargeMinor);

        return [
            'currency_code' => $restaurant->currency_code,
            'currency_minor_unit' => max(0, min(4, (int) $restaurant->currency_minor_unit)),
            'subtotal_minor' => $subtotalMinor,
            'discount_minor' => $discountMinor,
            'taxable_amount_minor' => $taxableBase,
            'tax_rate_bps' => $taxRateBps,
            'tax_inclusive' => $taxInclusive,
            'tax_minor' => $taxMinor,
            'service_charge_bps' => $serviceBps,
            'service_charge_minor' => $serviceChargeMinor,
            'total_minor' => $totalMinor,
            'estimated_prep_minutes' => $maxPrepMinutes ?: 15,
            'discount' => $discountModel,
            'items' => $calculatedItems,
        ];
    }
}
