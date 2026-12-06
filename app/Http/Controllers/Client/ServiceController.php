<?php

namespace App\Http\Controllers\Client;

use App\Concerns\PresentsInvoices;
use App\Concerns\PresentsServices;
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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** A customer's own hosting; someone else's is a 404. */
class ServiceController extends Controller
{
    use PresentsInvoices, PresentsServices;

    public function index(Request $request): Response
    {
        return Inertia::render('client/services/Index', [
            'services' => $request->user()->services()->latest('id')->paginate(12)->through($this->customerRow(...)),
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
                ...$this->customerRow($service),
                'limits' => $limits($service->package_slug),
                'suspend_reason' => $service->status === ServiceStatus::Suspended ? $service->suspend_reason : null,
                'delete_after' => $service->status === ServiceStatus::Terminated ? $service->delete_after?->toIso8601String() : null,
            ],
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
        return $request->user()->services()->with('server.packages')->findOrFail($service);
    }

    /** @return array<string, mixed> */
    private function customerRow(Service $service): array
    {
        $row = $this->serviceRow($service);

        // That the staff have something to fix is not the customer's problem.
        return $service->status === ServiceStatus::Failed ? ['status' => ServiceStatus::Pending] + $row : $row;
    }

    /** @return array<string, mixed>|null */
    private function limits(?ServerPackage $package): ?array
    {
        return $package?->only(['storage_mb', 'websites', 'databases', 'mailboxes', 'bandwidth_gb']);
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
