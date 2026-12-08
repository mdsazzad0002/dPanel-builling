<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BillingCycle;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Service;
use App\Services\Provisioning\PanelSync;
use App\Services\Provisioning\ProvisioningException;
use App\Support\Currencies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** What is on a dPanel server, next to what is sold here: the staff choose what stays. */
class ServerSyncController extends Controller
{
    /** Each change can take the panel some seconds. */
    private const AT_ONCE = 25;

    public function __construct(private readonly PanelSync $sync) {}

    public function show(Server $server): Response
    {
        abort_if($server->isProxmox(), 404);
        $page = ['server' => $server->only(['id', 'name', 'url']), 'at_once' => self::AT_ONCE, 'currency' => Currencies::main()->value];
        try {
            $inventory = $this->sync->inventory($server);
        } catch (ProvisioningException $e) {
            return Inertia::render('admin/servers/Sync', [...$page, 'error' => $e->getMessage(), 'accounts' => [], 'websites' => [], 'packages' => [], 'plans' => [], 'missing' => []]);
        }
        $services = $this->sync->services($inventory);
        $kept = $server->keptItems()->get()->groupBy('kind')->map->pluck('ref');
        $isKept = fn (string $kind, int|string $ref): bool => $kept->get($kind)?->contains((string) $ref) ?? false;
        $sold = Plan::query()->pluck('name', 'package_slug');

        return Inertia::render('admin/servers/Sync', [
            ...$page,
            'error' => null,
            'accounts' => $inventory['accounts']->map(fn (array $account) => [
                ...$account,
                'service_id' => $services->get((string) $account['external_id'])?->id,
                'kept' => $isKept('account', $account['user_id']),
            ])->values(),
            'websites' => $inventory['websites']->map(fn (array $website) => [...$website, 'kept' => $isKept('website', $website['id'])])->values(),
            'packages' => $inventory['plans']->map(fn (array $package) => [...$package, 'sold_as' => $sold->get($package['slug']), 'kept' => $isKept('package', $package['slug'])])->values(),
            'plans' => Plan::query()->with('prices')->whereHas('servers', fn ($query) => $query->whereKey($server->id))
                ->whereIn('package_slug', $inventory['plans']->keys())->orderBy('sort_order')->orderBy('name')->get()->map(fn (Plan $plan) => [
                    ...$plan->only(['id', 'name']),
                    'prices' => $plan->pricesIn(Currencies::main())->map->only(['cycle', 'amount']),
                ]),
            // Sold here, and the panel does not know them.
            'missing' => $server->services()->with('user')->where(Service::onServer(...))->whereNotNull('activated_at')
                ->whereNotIn('external_id', $inventory['accounts']->pluck('external_id')->filter())->orderBy('id')->get()
                ->map(fn (Service $service) => [...$service->only(['id', 'plan_name', 'status']), 'email' => $service->user->email]),
        ]);
    }

    public function store(Request $request, Server $server): RedirectResponse
    {
        abort_if($server->isProxmox(), 404);
        $data = $request->validate([
            'accounts' => ['array', 'list'],
            'accounts.*.user_id' => ['required', 'integer', 'distinct'],
            'accounts.*.email' => ['required', 'string', 'max:255'],
            'accounts.*.action' => ['required', Rule::in(['bill', 'keep', 'remove'])],
            'accounts.*.plan_id' => ['nullable', 'required_if:accounts.*.action,bill', 'integer'],
            'accounts.*.cycle' => ['nullable', 'required_if:accounts.*.action,bill', Rule::enum(BillingCycle::class)],
            // Not in the past: the customer would be suspended for an invoice they never got.
            'accounts.*.next_due_at' => ['nullable', 'required_if:accounts.*.action,bill', 'date_format:Y-m-d', 'after:today', 'before:+5 years'],
            'websites' => ['array', 'list'],
            'websites.*.id' => ['required', 'string', 'max:100', 'distinct'],
            'websites.*.domain' => ['required', 'string', 'max:255'],
            'websites.*.action' => ['required', Rule::in(['keep', 'give', 'remove'])],
            'websites.*.owner_id' => ['nullable', 'required_if:websites.*.action,give', 'integer'],
            'packages' => ['array', 'list'],
            'packages.*.slug' => ['required', 'string', 'max:100', 'distinct'],
            'packages.*.action' => ['required', Rule::in(['keep', 'remove'])],
            'confirmed' => ['boolean'],
        ], [], ['accounts.*.plan_id' => __('plan'), 'accounts.*.cycle' => __('cycle'), 'accounts.*.next_due_at' => __('next due date'), 'websites.*.owner_id' => __('account')]);

        $all = collect($data)->only(['accounts', 'websites', 'packages'])->flatten(1);
        $problem = match (true) {
            $all->isEmpty() => __('Choose something first.'),
            $all->count() > self::AT_ONCE => __('At most :count at a time.', ['count' => self::AT_ONCE]),
            $all->contains('action', 'remove') && ! $request->boolean('confirmed') => __('Confirm what is removed.'),
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['sync' => $problem]);
        }

        set_time_limit(600);
        try {
            $result = $this->sync->apply($server, $data, $request->user());
        } catch (ProvisioningException $e) {
            throw ValidationException::withMessages(['sync' => $e->getMessage()]);
        }
        Inertia::flash('problems', $result['problems']);
        Inertia::flash('toast', [
            'type' => $result['problems'] === [] ? 'success' : 'warning',
            'message' => trans_choice('{0} Nothing was changed.|{1} :count change done.|[2,*] :count changes done.', $result['done']),
        ]);

        return to_route('admin.servers.sync.show', $server);
    }
}
