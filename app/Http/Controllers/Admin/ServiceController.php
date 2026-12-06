<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PresentsInvoices;
use App\Concerns\PresentsServices;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Jobs\FulfilOrderItem;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Service;
use App\Models\ServiceEvent;
use App\Services\Billing\BillingException;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ServiceController extends Controller
{
    use PresentsInvoices, PresentsServices;

    public function __construct(private readonly ServiceManager $services) {}

    public function index(Request $request): Response
    {
        $filter = $request->string('filter')->toString();
        $search = $request->string('search')->trim()->toString();
        $filters = ['attention', 'terminate', ...array_column(ServiceStatus::cases(), 'value')];

        $services = Service::query()->with(['user', 'server'])->withExists(['orderItems as has_problem' => OrderItem::withProblem(...)])
            ->when($filter === 'attention', Service::needingAttention(...))
            ->when($filter === 'terminate', Service::toTerminate(...))
            ->when(ServiceStatus::tryFrom($filter), fn (Builder $query, ServiceStatus $status) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $query) => $query->where('plan_name', 'like', $like)
                    ->orWhereHas('user', fn (Builder $query) => $query->where('email', 'like', $like)->orWhere('name', 'like', $like)));
            })
            ->latest('id')->paginate(30)->withQueryString();

        return Inertia::render('admin/services/Index', [
            'services' => $services->through(fn (Service $service) => [
                ...$this->serviceRow($service),
                'customer' => $service->user->only(['name', 'email']),
                'server' => $service->server?->name,
                'needs_attention' => $service->getAttribute('has_problem') && $service->status !== ServiceStatus::Terminated,
            ]),
            'filter' => in_array($filter, $filters, true) ? $filter : '',
            'filters' => $filters,
            'search' => $search,
            'attention_count' => Service::query()->tap(Service::needingAttention(...))->count(),
            'terminate_count' => Service::query()->tap(Service::toTerminate(...))->count(),
        ]);
    }

    public function show(Service $service): Response
    {
        $status = $service->status;
        $hasServer = $service->server !== null;
        $canChangePlan = $hasServer && in_array($status, [ServiceStatus::Active, ServiceStatus::Suspended], true);

        return Inertia::render('admin/services/Show', [
            'service' => [
                ...$this->serviceRow($service),
                ...$service->only(['package_slug', 'external_id', 'panel_user_id', 'suspend_reason']),
                'activated_at' => $service->activated_at?->toIso8601String(),
                'delete_after' => $service->delete_after?->toIso8601String(),
            ],
            'customer' => $service->user->only(['name', 'email']),
            'server' => $service->server?->only(['id', 'name']),
            'vps' => $service->isVps() ? [
                ...$service->only(['vm_id', 'hostname']),
                'os' => $service->server?->templates()[(string) $service->os]['name'] ?? $service->os,
                'ip_address' => $service->ipAddress?->address,
                'node' => $service->server?->config['node'] ?? null,
            ] : null,
            'problems' => $status === ServiceStatus::Terminated ? []
                : $service->orderItems()->tap(OrderItem::withProblem(...))->get()->map->only(['id', 'kind', 'plan_name', 'error']),
            'can' => [
                'suspend' => $hasServer && $status === ServiceStatus::Active,
                'restore' => $hasServer && $service->canBeRestored(),
                'terminate' => $hasServer && in_array($status, [ServiceStatus::Active, ServiceStatus::Suspended, ServiceStatus::Failed], true),
                'change_plan' => $canChangePlan,
            ],
            'has_open_upgrade' => $canChangePlan && $this->services->openUpgrade($service) !== null,
            'plans' => $canChangePlan ? $this->otherPlans($service)->map(fn (Plan $plan) => [
                ...$plan->only(['id', 'name']), 'amount' => $plan->prices->first()?->amount,
            ]) : [],
            'invoices' => Invoice::query()->whereHas('order.items', fn (Builder $query) => $query->where('service_id', $service->id))
                ->latest('id')->get()->map(fn (Invoice $invoice) => $this->invoiceRow($invoice)),
            'events' => $service->events()->with('user')->latest('id')->get()->map(fn (ServiceEvent $event) => [
                ...$event->only(['id', 'action', 'note']),
                'by' => $event->user->name ?? 'System',
                'created_at' => $event->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function retry(Service $service): RedirectResponse
    {
        $count = DB::transaction(function () use ($service): int {
            $service = Service::query()->lockForUpdate()->findOrFail($service->id);
            if ($service->status === ServiceStatus::Terminated) {
                return 0;
            }
            $items = $service->orderItems()->tap(OrderItem::withProblem(...))->get();
            if ($items->isNotEmpty() && $service->status === ServiceStatus::Failed) {
                $service->update(['status' => ServiceStatus::Pending]);
            }
            foreach ($items as $item) {
                $item->update(['error' => null]);
                FulfilOrderItem::dispatch($item)->afterCommit();
            }

            return $items->count();
        });

        return $count > 0
            ? $this->done($service, __('It is being tried again. This can take a minute.'))
            : $this->done($service, __('There is nothing to try again.'), 'info');
    }

    public function suspend(Request $request, Service $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $this->attempt(fn () => $this->services->suspend($service, $request->user(), $data['reason'] ?? null));

        return $this->done($service, __('Service suspended.'));
    }

    public function restore(Request $request, Service $service): RedirectResponse
    {
        $this->attempt(fn () => $this->services->restore($service, $request->user()));

        return $this->done($service, __('Service restored.'));
    }

    public function terminate(Request $request, Service $service): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->attempt(fn () => $this->services->terminate($service, $request->user(), $data['note'] ?? null));

        return $this->done($service, __('Service terminated.'));
    }

    public function changePlan(Request $request, Service $service): RedirectResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'integer', 'exists:plans,id']]);
        $plan = $this->otherPlans($service)->find((int) $data['plan_id'])
            ?? throw ValidationException::withMessages(['plan_id' => __('This service cannot change to that plan.')]);
        $this->attempt(fn () => $this->services->changePlan($service, $plan, $request->user()));

        return $this->done($service, __('Plan changed.'));
    }

    /** @param callable(): void $action */
    private function attempt(callable $action): void
    {
        try {
            $action();
        } catch (BillingException|ProvisioningException $e) {
            throw ValidationException::withMessages(['service' => $e->getMessage()]);
        }
    }

    private function done(Service $service, string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('admin.services.show', $service);
    }

    /**
     * Plans its server can host, hidden ones too. `prices` has only the price for this service.
     *
     * @return Collection<int, Plan>
     */
    private function otherPlans(Service $service): Collection
    {
        $price = fn ($query) => $query->where('currency', $service->currency)->where('cycle', $service->cycle);

        return Plan::query()->with(['prices' => $price])->whereHas('prices', $price)
            ->when($service->plan_id !== null, fn (Builder $query) => $query->whereKeyNot($service->plan_id))
            ->whereHas('servers', fn (Builder $query) => $query->whereKey($service->server_id)
                ->whereHas('packages', fn (Builder $query) => $query->whereColumn('server_packages.slug', 'plans.package_slug')))
            ->orderBy('sort_order')->orderBy('name')->get();
    }
}
