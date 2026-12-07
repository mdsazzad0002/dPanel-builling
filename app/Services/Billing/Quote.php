<?php

namespace App\Services\Billing;

use App\Enums\Currency;
use App\Models\Coupon;
use App\Models\PlanPrice;
use App\Models\Setting;
use App\Support\Money;

/** What an order costs. Tax comes on top, after the discount. */
final readonly class Quote
{
    private function __construct(
        public int $subtotal,
        public int $discount,
        public ?string $taxName,
        public int $taxRate,
        public int $tax,
        public int $total,
    ) {}

    public static function for(PlanPrice $price, ?Coupon $coupon = null): self
    {
        return self::of($price->amount + $price->setup_fee, $price->currency, $coupon);
    }

    public static function of(int $subtotal, Currency $currency, ?Coupon $coupon = null): self
    {
        $discount = min($subtotal, $currency->round($coupon?->discountOn($subtotal) ?? 0));
        $taxRate = Money::toMinor((string) Setting::read('tax_rate', '0'));
        $tax = $currency->round(intdiv(($subtotal - $discount) * $taxRate + 5000, 10000));

        return new self(
            $subtotal,
            $discount,
            $taxRate > 0 ? Setting::read('tax_name', 'Tax') : null,
            $taxRate,
            $tax,
            $subtotal - $discount + $tax,
        );
    }
}
