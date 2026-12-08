<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BillingCycle;
use App\Enums\PlanCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlanRequest;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Server;
use App\Services\Provisioning\PackageSync;
use App\Support\Currencies;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function index(): Response
    {
        $plans = Plan::query()->with(['prices', 'servers.packages'])->orderBy('sort_order')->orderBy('name')->get()
            ->sortBy(fn (Plan $plan) => array_search($plan->category, PlanCategory::cases(), true))->values();

        return Inertia::render('admin/plans/Index', [
            'plans' => $plans->map(fn (Plan $plan) => [
                ...$plan->only(['id', 'name', 'is_public', 'is_featured']),
                'package' => $plan->own_limits === null ? $plan->package_slug : null,
                'category' => $plan->category->label(),
                'available' => $plan->availablePackages()->isNotEmpty(),
                'servers' => $plan->servers->pluck('name'),
                'prices' => $plan->prices->map(fn (PlanPrice $price) => $price->only(['currency', 'cycle', 'amount'])),
            ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(PlanRequest $request, PackageSync $packages): RedirectResponse
    {
        return $this->save($request, new Plan, $packages, __('Plan added.'));
    }

    public function edit(Plan $plan): Response
    {
        return $this->form($plan->load(['prices', 'servers']));
    }

    public function update(PlanRequest $request, Plan $plan, PackageSync $packages): RedirectResponse
    {
        return $this->save($request, $plan, $packages, __('Plan saved.'));
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        $plan->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Plan deleted.')]);

        return to_route('admin.plans.index');
    }

    private function save(PlanRequest $request, Plan $plan, PackageSync $packages, string $message): RedirectResponse
    {
        DB::transaction(function () use ($request, $plan): void {
            $limits = $request->ownLimits();
            $plan->fill([
                ...$request->safe()->only(['name', 'description', 'category', 'features', 'is_public', 'is_featured', 'sort_order']),
                // A package of ours stays the same one, so hosting that was sold follows its limits.
                'package_slug' => match (true) {
                    $limits === null => $request->string('package_slug')->value(),
                    $plan->own_limits !== null => $plan->package_slug,
                    default => Plan::newPackageSlug(),
                },
                'own_limits' => $limits,
                'access' => $request->access(),
            ])->save();
            $plan->servers()->sync($request->serverIds());

            $kept = [];
            foreach ($request->prices() as $price) {
                $kept[] = $plan->prices()->updateOrCreate(
                    ['currency' => $price['currency'], 'cycle' => $price['cycle']],
                    ['amount' => $price['amount'], 'setup_fee' => $price['setup_fee']],
                )->id;
            }
            $plan->prices()->whereNotIn('id', $kept)->delete();
        });
        $errors = $packages->send($plan);
        Inertia::flash('toast', $errors === []
            ? ['type' => 'success', 'message' => $message]
            : ['type' => 'warning', 'message' => __('Saved, but the limits are not on every server yet; this is tried again each night, or press Sync packages on the server page.').' '.implode(' ', $errors)]);

        return to_route('admin.plans.index');
    }

    private function form(?Plan $plan): Response
    {
        $prices = [];
        foreach ($plan->prices ?? [] as $price) {
            $prices[$price->currency->value][$price->cycle->value] = [
                'amount' => Money::toDecimal($price->amount),
                'setup_fee' => $price->setup_fee > 0 ? Money::toDecimal($price->setup_fee) : '',
            ];
        }

        $own = Plan::query()->whereNotNull('own_limits')->pluck('package_slug')->all();

        return Inertia::render('admin/plans/Edit', [
            'plan' => $plan === null ? null : [
                ...$plan->only(['id', 'name', 'description', 'category', 'is_public', 'is_featured', 'sort_order']),
                'package_slug' => $plan->own_limits === null ? $plan->package_slug : '',
                'limits' => $plan->own_limits,
                'access' => $plan->access,
                'features' => implode("\n", $plan->features ?? []),
                'server_ids' => $plan->servers->pluck('id'),
                'prices' => (object) $prices,
            ],
            'servers' => Server::query()->with('packages')->orderBy('name')->get()->map(fn (Server $server) => [
                ...$server->only(['id', 'name']),
                'takes_limits' => ! $server->isProxmox(),
                'packages' => $server->packages->whereNotIn('slug', $own)->map->only(['slug', 'name'])->values(),
            ]),
            'categories' => array_map(fn (PlanCategory $category) => $category->toArray(), PlanCategory::cases()),
            'permissions' => ['general' => PlanRequest::PERMISSIONS, 'reseller' => [...PlanRequest::PERMISSIONS, ...PlanRequest::RESELLER_PERMISSIONS]],
            'currency' => Currencies::main()->value,
            'other_currencies' => array_slice(Currencies::activeCodes(), 1),
            'cycles' => array_column(BillingCycle::cases(), 'value'),
        ]);
    }
}
