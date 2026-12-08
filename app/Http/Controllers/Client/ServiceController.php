<?php

namespace App\Http\Controllers\Client;

use App\Concerns\PresentsInvoices;
use App\Concerns\PresentsServices;
use App\Concerns\ReadsListQuery;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\ServerPackage;
use App\Models\Service;
use App\Services\Billing\BillingException;
use App\Services\Billing\ServiceUpgrader;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** A customer's own hosting; someone else's is a 404. */
class ServiceController extends Controller
{
    use PresentsInvoices, PresentsServices, ReadsListQuery;

    /** To a customer, one that failed is still being set up. */
    private const FILTERS = [
        'active' => [ServiceStatus::Active],
        'pending' => [ServiceStatus::Pending, ServiceStatus::Failed],
        'suspended' => [ServiceStatus::Suspended],
        'terminated' => [ServiceStatus::Terminated],
    ];

    public function index(Request $request): Response
    {
        $list = $this->listQuery($request, array_keys(self::FILTERS), ['plan_name', 'next_due_at']);
        $services = $request->user()->services()->with('server')
            ->when(self::FILTERS[$list['filter']] ?? null, fn (Builder $query, array $statuses) => $query->whereIn('status', $statuses))
            ->when($list['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('plan_name', 'like', $this->like($list['search']))->orWhere('hostname', 'like', $this->like($list['search']))))
            ->tap(fn ($query) => $this->sortList($query, $list));
        $counts = $request->user()->services()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('client/services/Index', [
            'services' => $services->paginate(12)->withQueryString()->through($this->customerServiceRow(...)),
            'list' => $list,
            'counts' => ['' => (int) $counts->sum(), ...array_map(fn (array $statuses) => (int) $counts->only(array_column($statuses, 'value'))->sum(), self::FILTERS)],
        ]);
    }

    public function show(Request $request, int $service, ServiceManager $manager, ServiceUpgrader $upgrader): Response
    {
        $service = $this->own($request, $service);
        $packages = $service->server?->packages->keyBy('slug') ?? collect();
        $limits = fn (string $slug): ?array => $this->limits($packages->get($slug));
        $canChange = in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true);

        return Inertia::render('client/services/Show', [
            'service' => [
                ...$this->customerServiceRow($service),
                'limits' => $limits($service->package_slug),
                'suspend_reason' => $service->status === ServiceStatus::Suspended ? $service->suspend_reason : null,
                'delete_after' => $service->status === ServiceStatus::Terminated ? $service->delete_after?->toIso8601String() : null,
            ],
            'vps' => $service->isVps() ? $this->vps($service) : null,
            // Asked from Proxmox after the page is shown: it can take a moment.
            'vps_state' => $service->isVps() && $service->status === ServiceStatus::Active && $service->vm_id !== null
                ? Inertia::defer(fn () => $this->vpsState($service, $manager))
                : null,
            'usage' => $this->usageOf($service),
            'renewal' => $this->renewal($request, $manager->openRenewal($service)),
            'is_suspended_for_payment' => $service->status === ServiceStatus::Suspended && $service->suspended_for_invoice_id !== null,
            'open_upgrade' => $canChange ? $this->openUpgrade($request, $manager->openUpgrade($service)) : null,
            'upgrades' => $upgrader->options($service)->map(fn (array $option) => [
                ...$option['plan']->only(['id', 'name', 'description']),
                'amount' => $option['price']->amount,
                'limits' => $limits($option['plan']->package_slug),
                'tax_name' => $option['quote']->taxName,
                'tax' => $option['quote']->tax,
                'total' => $option['quote']->total,
            ]),
            'invoices' => $request->user()->invoices()->whereIn('order_id', $service->orderItems()->select('order_id'))
                ->latest('id')->get()->map($this->invoiceRow(...)),
        ]);
    }

    public function login(Request $request, int $service, ServiceManager $manager): BaseResponse
    {
        $service = $this->own($request, $service);
        // Said here, because the manager's message names the internal status.
        if ($service->status !== ServiceStatus::Active) {
            throw ValidationException::withMessages(['service' => __('The control panel opens only while your hosting is active.')]);
        }

        try {
            return Inertia::location($manager->loginUrl($service));
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['service' => $e->getMessage()]);
        } catch (ProvisioningException $e) {
            report($e);
            throw ValidationException::withMessages(['service' => __('The control panel does not answer right now. Try again in a minute.')]);
        }
    }

    public function power(Request $request, int $service, ServiceManager $manager): RedirectResponse
    {
        $service = $this->own($request, $service);
        $done = [
            'start' => __('Your server is starting.'),
            'stop' => __('Your server was turned off.'),
            'shutdown' => __('Your server is shutting down.'),
            'reboot' => __('Your server is restarting.'),
        ];
        $action = $request->validate(['action' => ['required', 'string', Rule::in(array_keys($done))]])['action'];
        if (! $service->isVps() || $service->status !== ServiceStatus::Active) {
            throw ValidationException::withMessages(['service' => __('Your server can be started and stopped only while it is active.')]);
        }

        try {
            $manager->power($service, $action, $request->user());
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['service' => $e->getMessage()]);
        } catch (ProvisioningException $e) {
            report($e);
            throw ValidationException::withMessages(['service' => __('Your server does not answer right now. Try again in a minute.')]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $done[$action]]);

        return to_route('services.show', $service->id);
    }

    public function upgrade(Request $request, int $service, ServiceUpgrader $upgrader): RedirectResponse
    {
        $service = $this->own($request, $service);
        $data = $request->validate(['plan' => ['required', 'integer'], 'total' => ['required', 'integer', 'min:0']]);

        try {
            $plan = Plan::query()->whereKey($data['plan'])->first() ?? throw new BillingException(__('This upgrade is not possible now.'));
            $invoice = $upgrader->order($service, $plan, (int) $data['total']);
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['service' => $e->getMessage()]);
        }

        return to_route('invoices.show', $invoice);
    }

    private function own(Request $request, int $service): Service
    {
        return $request->user()->services()->with(['server.packages', 'ipAddress'])->findOrFail($service);
    }

    /** @return array<string, mixed>|null */
    private function limits(?ServerPackage $package): ?array
    {
        if ($package === null) {
            return null;
        }
        $limits = $package->only(['storage_mb', 'websites', 'databases', 'mailboxes', 'bandwidth_gb']);

        // A VPS package also has cores and memory.
        return $package->cpu_cores === null ? $limits : $limits + $package->only(['cpu_cores', 'memory_mb']);
    }

    /** @return array<string, mixed> how to reach the virtual server */
    private function vps(Service $service): array
    {
        $isReady = $service->status === ServiceStatus::Active;

        return [
            'hostname' => $service->hostname,
            'os' => $service->server?->templates()[(string) $service->os]['name'] ?? null,
            'ip_address' => $service->ipAddress?->address,
            'username' => 'root',
            // Their own server: it is theirs to see, and only while it runs.
            'root_password' => $isReady ? $service->root_password : null,
        ];
    }

    /** @return array<string, mixed>|null null when Proxmox does not answer */
    private function vpsState(Service $service, ServiceManager $manager): ?array
    {
        try {
            return $manager->vpsState($service);
        } catch (ProvisioningException $e) {
            report($e);

            return null;
        } catch (BillingException) {
            return null;
        }
    }

    /** @return array<string, mixed>|null the unpaid invoice of the next cycle */
    private function renewal(Request $request, ?OrderItem $item): ?array
    {
        $invoice = $item === null ? null : $request->user()->invoices()->where('order_id', $item->order_id)->where('status', InvoiceStatus::Unpaid)->first();

        return $invoice === null ? null : [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'balance' => $invoice->balance(),
            'currency' => $invoice->currency,
            'due_at' => $invoice->due_at?->toIso8601String(),
            'is_overdue' => $invoice->due_at?->isPast() ?? false,
        ];
    }

    /** @return array{plan_name: string, unpaid_invoice: int|null}|null */
    private function openUpgrade(Request $request, ?OrderItem $item): ?array
    {
        return $item === null ? null : [
            'plan_name' => $item->plan_name,
            'unpaid_invoice' => $request->user()->invoices()->where('order_id', $item->order_id)->where('status', InvoiceStatus::Unpaid)->value('id'),
        ];
    }
}
