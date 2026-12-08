<?php

namespace App\Services\Billing;

use App\Enums\OrderStatus;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\User;
use App\Notifications\InvoiceCreated;
use Illuminate\Support\Facades\DB;

class OrderPlacer
{
    public function __construct(private readonly ServerPicker $servers, private readonly InvoiceMaker $invoices) {}

    /**
     * @param  int  $expectedTotal  what the customer saw when they agreed
     * @param  array<string, string|null>  $details  billing details
     * @param  array{os?: string, hostname?: string}  $options  chosen for a VPS
     */
    public function place(User $user, Plan $plan, PlanPrice $price, ?string $couponCode, int $expectedTotal, array $details, array $options = []): Invoice
    {
        $invoice = DB::transaction(function () use ($user, $plan, $price, $couponCode, $expectedTotal, $details, $options): Invoice {
            // One order at a time for each customer, and for each coupon.
            User::query()->lockForUpdate()->findOrFail($user->id);
            $coupon = $couponCode === null ? null : $this->coupon($couponCode, $user, $price);

            $quote = Quote::for($price, $details['country'] ?? null, $coupon);
            if ($quote->total !== $expectedTotal) {
                throw new BillingException(__('The price has changed. Check the new total and order again.'));
            }

            $server = $this->servers->pick($plan, $user);
            $user->profile()->updateOrCreate([], $details);

            $order = $user->orders()->create([
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'status' => OrderStatus::Pending,
                'currency' => $price->currency,
                'total' => $quote->total,
            ]);
            $order->items()->create([
                'plan_id' => $plan->id,
                'server_id' => $server->id,
                'plan_name' => $plan->name,
                'package_slug' => $plan->package_slug,
                'cycle' => $price->cycle,
                'amount' => $price->amount,
                'setup_fee' => $price->setup_fee,
                'options' => $options === [] ? null : $options,
            ]);

            $months = $price->cycle->months();
            $lines = [['description' => "{$plan->name}, {$months} ".($months === 1 ? 'month' : 'months'), 'amount' => $price->amount]];
            if ($price->setup_fee > 0) {
                $lines[] = ['description' => 'Setup', 'amount' => $price->setup_fee];
            }

            return $this->invoices->make($user, $order, $quote, $lines, $details);
        });

        $user->notify(new InvoiceCreated($invoice));

        return $invoice;
    }

    private function coupon(string $code, User $user, PlanPrice $price): Coupon
    {
        $coupon = Coupon::withCode($code)->lockForUpdate()->first();
        $problem = $coupon === null ? 'This coupon is not valid.' : $coupon->problemFor($user, $price->currency);

        return $coupon !== null && $problem === null ? $coupon : throw new BillingException(__((string) $problem));
    }
}
