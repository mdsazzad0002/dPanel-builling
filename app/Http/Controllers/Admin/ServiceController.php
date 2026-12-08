<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PresentsInvoices;
use App\Concerns\PresentsServices;
use App\Concerns\PresentsTransfers;
use App\Concerns\ReadsListQuery;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Jobs\FulfilOrderItem;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Service;
use App\Models\ServiceEvent;
use App\Models\User;
use App\Services\Billing\BillingException;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceManager;
use App\Services\Provisioning\ServiceMover;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

class ServiceController extends Controller
{
    use PresentsInvoices, PresentsServices, PresentsTransfers, ReadsListQuery;

    public function __construct(private readonly ServiceManager $services, private readonly ServiceMover $mover) {}

    public function index(Request $request): Response
    {
        $statuses = array_column(ServiceStatus::cases(), 'value');
        $list = $this->listQuery($request, ['attention', 'terminate', ...$statuses], ['plan_name', 'next_due_at']);

        $services = Service::query()->with(['user', 'server'])->withExists(['orderItems as has_problem' => OrderItem::withProblem(...)])
            ->when($list['filter'] === 'attention', Service::needingAttention(...))
            ->when($list['filter'] === 'terminate', Service::toTerminate(...))
            ->when(ServiceStatus::tryFrom($list['filter']), fn (Builder $query, ServiceStatus $status) => $query->where('status', $status))
            ->tap(fn (Builder $query) => $this->searchWithCustomer($query, ['plan_name', 'hostname'], $list['search']))
            ->tap(fn (Builder $query) => $this->sortList($query, $list))
            ->paginate(30)->withQueryString();
        $counts = Service::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('admin/services/Index', [
            'services' => $services->through(fn (Service $service) => [
                ...$this->serviceRow($service),
                'customer' => $service->user->only(['name', 'email']),
                'server' => $service->server?->name,
                'needs_attention' => $service->getAttribute('has_problem') && $service->status !== ServiceStatus::Terminated,
            ]),
            'list' => $list,
            'counts' => [
                '' => (int) $counts->sum(),
                'attention' => Service::query()->tap(Service::needingAttention(...))->count(),
                'terminate' => Service::query()->tap(Service::toTerminate(...))->count(),
                ...array_map(intval(...), $counts->all()),
            ],
        ]);
    }

    public function show(Service $service): Response
    {
        $status = $service->status;
        $hasServer = $service->server !== null;
        $transfer = $service->transfers()->with(['fromServer', 'toServer', 'extraServer'])->latest('id')->first();
        $isMoving = $transfer?->isOpen() ?? false;
        $canMove = $hasServer && $status === ServiceStatus::Active && ! $isMoving;
        $canChangePlan = $hasServer && in_array($status, [ServiceStatus::Active, ServiceStatus::Suspended], true);

        return Inertia::render('admin/services/Show', [
            'service' => [
                ...$this->serviceRow($service),
                ...$service->only(['package_slug', 'external_id', 'panel_user_id', 'suspend_reason']),
                'activated_at' => $service->activated_at?->toIso8601String(),
                'delete_after' => $service->delete_after?->toIso8601String(),
            ],
            'usage' => $this->usageOf($service),
            'customer' => $service->user->only(['id', 'name', 'email']),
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
                'login' => $hasServer && $status === ServiceStatus::Active && ! $service->isVps(),
                'suspend' => $hasServer && $status === ServiceStatus::Active,
                'restore' => $hasServer && $service->canBeRestored(),
                'terminate' => $hasServer && ! $isMoving && in_array($status, [ServiceStatus::Active, ServiceStatus::Suspended, ServiceStatus::Failed], true),
                'change_plan' => $canChangePlan,
                'change_owner' => $canMove,
                'move' => $canMove && ! $service->isVps(),
            ],
            'transfer' => $transfer === null ? null : $this->transferRow($transfer),
            'targets' => $canMove ? $this->mover->targets($service->server, $service->package_slug)->map->only(['id', 'name'])->values() : [],
            'has_open_upgrade' => $canChangePlan && $this->services->openUpgrade($service) !== null,
            'plans' => $canChangePlan ? $this->otherPlans($service)->map(fn (Plan $plan) => [
                ...$plan->only(['id', 'name']), 'amount' => $plan->priceIn($service->currency, $service->cycle)?->amount,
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

    /** Into the control panel of the customer, with the same one-time link that they get. */
    public function login(Service $service): BaseResponse
    {
        $url = '';
        $this->attempt(function () use ($service, &$url): void {
            $url = $this->services->loginUrl($service);
        });

        return Inertia::location($url);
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

    public function changeOwner(Request $request, Service $service): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255'], 'note' => ['nullable', 'string', 'max:255']]);
        $to = User::query()->where('email', $data['email'])->first()
            ?? throw ValidationException::withMessages(['email' => __('There is no customer with this email address. They must register first.')]);
        $this->attempt(fn () => $this->services->changeOwner($service, $to, $request->user(), $data['note'] ?? null));

        return $this->done($service, __('This hosting now belongs to :name.', ['name' => $to->name]));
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
     * Plans its server can host, hidden ones too, with a price for this service.
     *
     * @return Collection<int, Plan>
     */
    private function otherPlans(Service $service): Collection
    {
        return Plan::query()->with('prices')
            ->when($service->plan_id !== null, fn (Builder $query) => $query->whereKeyNot($service->plan_id))
            ->whereHas('servers', fn (Builder $query) => $query->whereKey($service->server_id)
                ->whereHas('packages', fn (Builder $query) => $query->whereColumn('server_packages.slug', 'plans.package_slug')))
            ->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn (Plan $plan) => $plan->priceIn($service->currency, $service->cycle) !== null)->values();
    }
}
