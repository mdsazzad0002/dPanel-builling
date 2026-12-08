<?php

namespace App\Services\Provisioning;

use App\Enums\InvoiceStatus;
use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use App\Enums\ServiceStatus;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\User;
use App\Notifications\ServiceChanged;
use App\Services\Billing\BillingException;
use App\Services\Billing\PaymentRecorder;
use App\Services\Billing\ServerPicker;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Everything that changes the account or machine behind a service. One change
 * at a time for each service, and always from its present status: dPanel
 * reopens a suspended account when it is provisioned again, so a late retry
 * must never get there.
 *
 * A BillingException is for the person at the screen. A ProvisioningException
 * means the server refused or did not answer; then nothing is changed here,
 * and doing it again is safe.
 */
class ServiceManager
{
    public function __construct(private readonly PaymentRecorder $payments, private readonly ServerPicker $picker) {}

    /** Does what a paid order item is for. Doing it twice changes nothing. */
    public function fulfil(OrderItem $item): void
    {
        $service = $item->service ?? throw new BillingException(__('This order has no service.'));

        $this->exclusively($service, function (Service $service) use ($item): void {
            $item = $item->refresh();
            if ($item->fulfilled_at !== null || $item->order->status !== OrderStatus::Paid) {
                return;
            }
            match ($item->kind) {
                OrderItemKind::New => $this->provision($service, $item),
                OrderItemKind::Upgrade => $this->upgrade($service, $item),
                OrderItemKind::Renewal => $this->renew($service, $item),
            };
        });
    }

    public function suspend(Service $service, ?User $staff, ?string $reason): void
    {
        $this->exclusively($service, function (Service $service) use ($staff, $reason): void {
            $this->mustBe($service, ServiceStatus::Active);
            $this->provisioner($service)->suspend($service);
            $this->change($service, ['status' => ServiceStatus::Suspended, 'suspend_reason' => $reason, 'suspended_for_invoice_id' => null], 'suspended', $staff, $reason);
            $service->user->notify(new ServiceChanged($service));
        });
    }

    /** The renewal invoice was not paid in time. Paying it opens the account again. */
    public function suspendForInvoice(Service $service, Invoice $invoice): void
    {
        $this->exclusively($service, function (Service $service) use ($invoice): void {
            $this->mustBe($service, ServiceStatus::Active);
            $reason = "Invoice {$invoice->number} is not paid.";
            $this->provisioner($service)->suspend($service);
            $this->change($service, ['status' => ServiceStatus::Suspended, 'suspend_reason' => $reason, 'suspended_for_invoice_id' => $invoice->id], 'suspended', null, $reason);
            $service->user->notify(new ServiceChanged($service));
        });
    }

    /** Opens a suspended account, or a terminated one whose data still exists. */
    public function restore(Service $service, ?User $staff): void
    {
        $this->exclusively($service, function (Service $service) use ($staff): void {
            if (! $service->canBeRestored()) {
                throw new BillingException(__('This service cannot be restored.'));
            }
            if ($service->status === ServiceStatus::Terminated && ! $service->isVps() && $this->picker->hasHosting($service->user, $service)) {
                throw new BillingException(__('The customer has other hosting now. Each customer has one hosting package.'));
            }
            $panelUserId = $this->provisioner($service)->unsuspend($service);
            DB::transaction(function () use ($service, $staff, $panelUserId): void {
                $values = ['status' => ServiceStatus::Active, 'suspend_reason' => null, 'suspended_for_invoice_id' => null, 'delete_after' => null];
                if ($service->activated_at === null) {
                    // The account was made, but the answer never came: the paid time starts now.
                    $values += $this->activation($service, $panelUserId);
                    $service->orderItems()->where('kind', OrderItemKind::New)->update(['fulfilled_at' => now(), 'error' => null]);
                }
                $this->change($service, $values, 'restored', $staff);
            });
            $service->user->notify(new ServiceChanged($service, 'restored'));
        });
    }

    /** Closes the account now; the server deletes its data some time later (dPanel: 30 days). */
    public function terminate(Service $service, User $staff, ?string $note): void
    {
        $this->exclusively($service, function (Service $service) use ($staff, $note): void {
            $this->mustBe($service, ServiceStatus::Active, ServiceStatus::Suspended, ServiceStatus::Failed);
            $this->mustNotMove($service);

            $deleteAfter = $this->provisioner($service)->terminate($service);

            $hadAccount = $service->activated_at !== null;
            $this->change($service, ['status' => ServiceStatus::Terminated, 'delete_after' => $deleteAfter], 'terminated', $staff, $note);
            $this->cancelUnpaid($service);
            if ($hadAccount) {
                $service->user->notify(new ServiceChanged($service));
            }
        });
    }

    /** Another plan by the staff, without an invoice. The new price counts from the next cycle. */
    public function changePlan(Service $service, Plan $plan, User $staff): void
    {
        $this->exclusively($service, function (Service $service) use ($plan, $staff): void {
            $this->mustBe($service, ServiceStatus::Active, ServiceStatus::Suspended);
            if ($this->openUpgrade($service) !== null) {
                throw new BillingException(__('An upgrade of this service is not finished. Cancel its invoice first.'));
            }
            $price = $plan->priceIn($service->currency, $service->cycle)
                ?? throw new BillingException(__('This plan has no price for the currency and cycle of the service.'));

            $this->provisioner($service)->changePackage($service, $plan->package_slug);
            $this->change($service, [
                'plan_id' => $plan->id, 'plan_name' => $plan->name, 'package_slug' => $plan->package_slug, 'amount' => $price->amount,
            ], 'plan_changed', $staff, "{$service->plan_name} to {$plan->name}");
        });
    }

    /**
     * Gives the hosting to another customer. The paid time goes with it;
     * invoices that are paid stay with the customer who paid them.
     */
    public function changeOwner(Service $service, User $to, User $staff, ?string $note): void
    {
        $this->exclusively($service, function (Service $service) use ($to, $staff, $note): void {
            // dPanel reopens a suspended account when its email is changed.
            $this->mustBe($service, ServiceStatus::Active);
            $this->mustNotMove($service);
            $from = $service->user;
            if ($from->is($to)) {
                throw new BillingException(__('This hosting already belongs to this customer.'));
            }
            // dPanel has one account for each email on a server.
            if (! $service->isVps() && $this->picker->serversOf($to, $service)->contains($service->server_id)) {
                throw new BillingException(__(':name already has an account, or an open order, on the same server.', ['name' => $to->name]));
            }
            if (! $service->isVps() && $this->picker->hasHosting($to, $service)) {
                throw new BillingException(__(':name already has hosting. Each customer has one hosting package.', ['name' => $to->name]));
            }
            foreach (array_filter([$this->openUpgrade($service), $this->openRenewal($service)]) as $item) {
                $invoice = $item->order->status === OrderStatus::Paid ? null : Invoice::query()->where('order_id', $item->order_id)->first();
                if ($invoice === null) {
                    throw new BillingException(__('A paid order of this service is not done yet. Finish it first.'));
                }
                // With a payment on it this is refused. The new customer gets their own invoice.
                $this->payments->cancel($invoice);
            }

            $this->provisioner($service)->changeOwner($service, $to);

            $service->user_id = $to->id;
            $service->setRelation('user', $to);
            $this->change($service, [], 'owner_changed', $staff, mb_substr("{$from->email} to {$to->email}".($note === null ? '' : ". {$note}"), 0, 500));
            $from->notify(new ServiceChanged($service, 'given'));
            $to->notify(new ServiceChanged($service, 'received'));
        });
    }

    /** A link that logs the customer in to the panel; it works once, for about a minute. */
    public function loginUrl(Service $service): string
    {
        $this->mustBe($service, ServiceStatus::Active);

        return $this->provisioner($service)->loginUrl($service);
    }

    /**
     * How a virtual server is doing now.
     *
     * @return array<string, mixed>
     */
    public function vpsState(Service $service): array
    {
        return $this->vps($service)->state($service);
    }

    /**
     * Starts, stops or restarts a virtual server. Only while it is active: a
     * suspended one stays off.
     *
     * @param  'start'|'stop'|'shutdown'|'reboot'  $action
     */
    public function power(Service $service, string $action, User $by): void
    {
        $this->exclusively($service, function (Service $service) use ($action, $by): void {
            $this->mustBe($service, ServiceStatus::Active);
            $this->vps($service)->power($service, $action);
            $service->events()->create(['user_id' => $by->id, 'action' => "power_{$action}"]);
        });
    }

    /** Deletes the VM of a terminated service once the days to restore it are over. */
    public function purgeVps(Service $service): void
    {
        $this->exclusively($service, function (Service $service): void {
            if ($service->status !== ServiceStatus::Terminated || ($service->delete_after?->isFuture() ?? true)) {
                return;
            }
            $this->vps($service)->destroy($service);
            $service->events()->create(['action' => 'deleted', 'note' => 'The virtual server and its disk were deleted.']);
        });
    }

    private function vps(Service $service): ProxmoxProvisioner
    {
        $provisioner = $this->provisioner($service);

        return $provisioner instanceof ProxmoxProvisioner ? $provisioner : throw new BillingException(__('This service is not a virtual server.'));
    }

    /** An upgrade that waits for its payment, or is paid and not done yet. */
    public function openUpgrade(Service $service): ?OrderItem
    {
        return $this->open($service, OrderItemKind::Upgrade);
    }

    /** A renewal that waits for its payment, or is paid and not done yet. */
    public function openRenewal(Service $service): ?OrderItem
    {
        return $this->open($service, OrderItemKind::Renewal);
    }

    private function open(Service $service, OrderItemKind $kind): ?OrderItem
    {
        return $service->orderItems()->where('kind', $kind)->tap(OrderItem::open(...))->first();
    }

    /** Nobody should pay for a bigger plan or another cycle of closed hosting. */
    private function cancelUnpaid(Service $service): void
    {
        $orders = array_filter([$this->openUpgrade($service)?->order_id, $this->openRenewal($service)?->order_id]);
        foreach (Invoice::query()->where('status', InvoiceStatus::Unpaid)->whereIn('order_id', $orders)->get() as $invoice) {
            // With a payment on it, it stays for the staff.
            rescue(fn () => $this->payments->cancel($invoice), report: fn (\Throwable $e) => ! $e instanceof BillingException);
        }
    }

    private function provision(Service $service, OrderItem $item): void
    {
        if (! in_array($service->status, [ServiceStatus::Pending, ServiceStatus::Failed], true)) {
            return;
        }
        $panelUserId = $this->provisioner($service)->provision($service);

        DB::transaction(function () use ($service, $item, $panelUserId): void {
            $this->change($service, [
                'status' => ServiceStatus::Active, ...$this->activation($service, $panelUserId),
            ], 'activated', null);
            $item->update(['fulfilled_at' => now(), 'error' => null]);
        });
        $service->user->notify(new ServiceChanged($service));
    }

    private function upgrade(Service $service, OrderItem $item): void
    {
        if (! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            throw new BillingException(__('The service is not active, so its plan cannot be changed.'));
        }
        $this->provisioner($service)->changePackage($service, $item->package_slug);

        DB::transaction(function () use ($service, $item): void {
            $this->change($service, [
                'plan_id' => $item->plan_id, 'plan_name' => $item->plan_name, 'package_slug' => $item->package_slug, 'amount' => $item->amount,
            ], 'upgraded', null, "{$service->plan_name} to {$item->plan_name}");
            $item->update(['fulfilled_at' => now(), 'error' => null]);
        });
        $service->user->notify(new ServiceChanged($service, 'upgraded'));
    }

    /** One more cycle, from the old due date. Hosting suspended for this payment opens again. */
    private function renew(Service $service, OrderItem $item): void
    {
        $reopen = $service->status === ServiceStatus::Suspended && $service->suspended_for_invoice_id !== null;
        if (! $reopen && ! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            throw new BillingException(__('The service is :status, so the renewal was not applied. The customer may need a refund or a restore.', ['status' => $service->status->value]));
        }
        if ($reopen) {
            $this->provisioner($service)->unsuspend($service);
        }

        DB::transaction(function () use ($service, $item, $reopen): void {
            $until = ($service->next_due_at ?? now()->toImmutable())->addMonthsNoOverflow($service->cycle->months());
            if ($reopen) {
                $this->change($service, ['status' => ServiceStatus::Active, 'suspend_reason' => null, 'suspended_for_invoice_id' => null], 'restored', null, 'The invoice was paid.');
            }
            $this->change($service, ['next_due_at' => $until], 'renewed', null, 'Until '.$until->toFormattedDateString());
            $item->update(['fulfilled_at' => now(), 'error' => null]);
        });
        if ($reopen) {
            $service->user->notify(new ServiceChanged($service, 'restored'));
        }
    }

    /**
     * The customer pays for the time from now, not from the order.
     *
     * @return array<string, mixed>
     */
    private function activation(Service $service, ?int $panelUserId): array
    {
        return [
            'panel_user_id' => $panelUserId,
            'activated_at' => now(),
            'next_due_at' => now()->addMonthsNoOverflow($service->cycle->months()),
        ];
    }

    /** @param array<string, mixed> $values */
    private function change(Service $service, array $values, string $action, ?User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($service, $values, $action, $by, $note): void {
            $service->update($values);
            $service->events()->create(['user_id' => $by?->id, 'action' => $action, 'note' => $note]);
        });
    }

    private function mustBe(Service $service, ServiceStatus ...$allowed): void
    {
        if (! in_array($service->status, $allowed, true)) {
            throw new BillingException(__('This is not possible: the service is :status.', ['status' => $service->status->value]));
        }
    }

    private function mustNotMove(Service $service): void
    {
        if ($service->transfers()->tap(ServiceTransfer::open(...))->exists()) {
            throw new BillingException(__('This hosting is being moved to another server. Confirm or cancel that first.'));
        }
    }

    private function provisioner(Service $service): Provisioner
    {
        $server = $service->server;

        return $server instanceof Server ? $server->provisioner() : throw new BillingException(__('The server of this service was removed.'));
    }

    /**
     * @template T
     *
     * @param  callable(Service): T  $action  gets the service as it is now
     * @return T
     */
    public function exclusively(Service $service, callable $action): mixed
    {
        try {
            return Cache::lock("service:{$service->id}", 120)->block(5, fn () => $action($service->refresh()));
        } catch (LockTimeoutException) {
            throw new ProvisioningException('Another change of this service is still running. Try again in a minute.');
        }
    }
}
