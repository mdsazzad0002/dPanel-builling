<?php

namespace App\Services\Billing;

use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use App\Enums\ServiceStatus;
use App\Models\ClientProfile;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Service;
use App\Models\User;
use App\Notifications\InvoiceCreated;
use App\Services\Provisioning\ServiceManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A bigger plan on the same server. The customer pays the difference for the days that are left. */
class ServiceUpgrader
{
    public function __construct(private readonly InvoiceMaker $invoices, private readonly ServiceManager $services) {}

    /** @return Collection<int, array{plan: Plan, price: PlanPrice, quote: Quote}> cheapest first; empty when it cannot be upgraded now */
    public function options(Service $service): Collection
    {
        if ($service->status !== ServiceStatus::Active || ! ($service->next_due_at?->isFuture() ?? false) || $this->services->openUpgrade($service) !== null) {
            return collect();
        }

        return Plan::query()->where('is_public', true)->with('prices')
            ->when($service->plan_id !== null, fn (Builder $query) => $query->whereKeyNot($service->plan_id))
            ->whereHas('servers', fn (Builder $query) => $query->whereKey($service->server_id)
                ->whereHas('packages', fn (Builder $query) => $query->whereColumn('server_packages.slug', 'plans.package_slug')))
            ->get()->toBase()
            ->map(function (Plan $plan) use ($service): ?array {
                $price = $plan->priceIn($service->currency, $service->cycle);

                return $price !== null && $price->amount > $service->amount
                    ? ['plan' => $plan, 'price' => $price, 'quote' => Quote::of($this->charge($service, $price->amount), $service->currency, $service->user->profile?->country)]
                    : null;
            })
            ->filter()->sortBy(fn (array $option) => $option['price']->amount)->values();
    }

    /** @param int $expectedTotal what the customer saw when they agreed */
    public function order(Service $service, Plan $plan, int $expectedTotal): Invoice
    {
        $invoice = DB::transaction(function () use ($service, $plan, $expectedTotal): Invoice {
            $user = User::query()->lockForUpdate()->findOrFail($service->user_id);
            $service = Service::query()->lockForUpdate()->findOrFail($service->id);
            $option = $this->options($service)->first(fn (array $option) => $option['plan']->is($plan))
                ?? throw new BillingException(__('This upgrade is not possible now.'));
            if ($option['quote']->total !== $expectedTotal) {
                throw new BillingException(__('The price has changed. Check the new total and order again.'));
            }

            $order = $user->orders()->create(['status' => OrderStatus::Pending, 'currency' => $service->currency, 'total' => $expectedTotal]);
            $order->items()->create([
                'kind' => OrderItemKind::Upgrade,
                'service_id' => $service->id,
                'plan_id' => $plan->id,
                'server_id' => $service->server_id,
                'plan_name' => $plan->name,
                'package_slug' => $plan->package_slug,
                'cycle' => $service->cycle,
                'amount' => $option['price']->amount,
            ]);

            return $this->invoices->make($user, $order, $option['quote'], [[
                'description' => "Upgrade from {$service->plan_name} to {$plan->name}, until {$service->next_due_at?->toFormattedDateString()}",
                'amount' => $option['quote']->subtotal,
            ]], $user->profile?->only(ClientProfile::FIELDS) ?? [], $service->next_due_at);
        });
        $invoice->user->notify(new InvoiceCreated($invoice));

        return $invoice;
    }

    /** Whole days, so the price stays the same from the page to the order. */
    private function charge(Service $service, int $newAmount): int
    {
        $end = $service->next_due_at ?? throw new BillingException(__('This upgrade is not possible now.'));
        $start = $end->subMonthsNoOverflow($service->cycle->months());
        // From 31 January to 28 February is 28 days, not a month back from the end.
        $start = $service->activated_at?->greaterThan($start) ? $service->activated_at : $start;
        $total = max(1, (int) ceil($start->diffInDays($end)));
        $left = min($total, max(0, (int) ceil(now()->diffInDays($end))));

        $step = $service->currency->step();

        return intdiv(($newAmount - $service->amount) * $left + $total * $step - 1, $total * $step) * $step;
    }
}
