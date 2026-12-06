<?php

namespace App\Services\Billing;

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
        return self::of($price->amount + $price->setup_fee, $coupon);
    }

    public static function of(int $subtotal, ?Coupon $coupon = null): self
    {
        $discount = $coupon?->discountOn($subtotal) ?? 0;
        $taxRate = Money::toMinor((string) Setting::read('tax_rate', '0'));
        $tax = intdiv(($subtotal - $discount) * $taxRate + 5000, 10000);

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
