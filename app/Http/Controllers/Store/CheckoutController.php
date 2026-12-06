<?php

namespace App\Http\Controllers\Store;

use App\Enums\BillingCycle;
use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\OrderRequest;
use App\Models\ClientProfile;
use App\Models\Coupon;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Setting;
use App\Services\Billing\BillingException;
use App\Services\Billing\OrderPlacer;
use App\Services\Billing\Quote;
use App\Support\Countries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function show(Request $request, Plan $plan): Response
    {
        $this->mustBeForSale($plan);
        $user = $request->user();
        $wanted = [$request->query('currency'), $request->session()->get('currency'), Setting::read('default_currency'), Currency::BDT->value];
        $available = $plan->prices->map(fn (PlanPrice $price) => $price->currency->value)->unique()->values()->all();
        $currency = Currency::from(array_values(array_intersect(array_filter($wanted, is_string(...)), $available))[0] ?? $available[0]);

        $prices = $plan->prices->where('currency', $currency)->sortBy(fn (PlanPrice $price) => $price->cycle->months())->values();
        $price = $prices->first(fn (PlanPrice $price) => $price->cycle->value === $request->query('cycle')) ?? $prices->firstOrFail();

        $code = $request->string('coupon')->trim()->toString();
        $coupon = $code === '' ? null : Coupon::withCode($code)->first();
        $problem = $code === '' ? null : ($coupon === null ? 'This coupon is not valid.' : $coupon->problemFor($user, $currency));
        $quote = Quote::for($price, $problem === null ? $coupon : null);

        return Inertia::render('store/Checkout', [
            'plan' => [...$plan->only(['id', 'name', 'description']), 'limits' => $plan->limits()],
            // For a VPS the customer chooses the system and may name the server.
            'operating_systems' => $plan->isVps() ? collect($plan->operatingSystems())->map(fn (string $name, string $key) => ['key' => $key, 'name' => $name])->values() : null,
            'prices' => $prices->map(fn (PlanPrice $price) => $price->only(['cycle', 'amount', 'setup_fee'])),
            'currency' => $currency->value,
            'cycle' => $price->cycle->value,
            'coupon' => $problem === null ? $coupon?->code : null,
            'coupon_error' => $problem === null ? null : __($problem),
            'quote' => [
                'discount' => $quote->discount,
                'tax_name' => $quote->taxName,
                'tax_rate' => $quote->taxRate,
                'tax' => $quote->tax,
                'total' => $quote->total,
            ],
            'profile' => $user->profile?->only(ClientProfile::FIELDS),
            'countries' => Countries::codes(),
        ]);
    }

    public function store(OrderRequest $request, Plan $plan, OrderPlacer $orders): RedirectResponse
    {
        $this->mustBeForSale($plan);
        $price = $plan->prices->first(fn (PlanPrice $price) => $price->currency === $request->enum('currency', Currency::class) && $price->cycle === $request->enum('cycle', BillingCycle::class));

        try {
            $invoice = $orders->place(
                $request->user(),
                $plan,
                $price ?? throw new BillingException(__('This plan is no longer sold that way. Choose again.')),
                $request->string('coupon')->trim()->toString() ?: null,
                $request->integer('total'),
                $request->details(),
                $request->options(),
            );
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['order' => $e->getMessage()]);
        }

        return to_route('invoices.show', $invoice);
    }

    private function mustBeForSale(Plan $plan): void
    {
        $plan->load(['prices', 'servers.packages']);
        abort_if(! $plan->is_public || ! $plan->canBeMade() || $plan->prices->isEmpty(), 404);
    }
}
