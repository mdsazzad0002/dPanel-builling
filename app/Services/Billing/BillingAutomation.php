<?php

namespace App\Services\Billing;

use App\Enums\DomainStatus;
use App\Enums\InvoiceStatus;
use App\Enums\OrderItemKind;
use App\Enums\PaymentStatus;
use App\Enums\ServiceStatus;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\InvoiceNotice;
use App\Models\OrderItem;
use App\Models\Service;
use App\Notifications\AutomationNeedsAttention;
use App\Notifications\InvoiceReminder;
use App\Services\Domains\DomainOrderer;
use App\Services\Provisioning\ServiceManager;
use App\Support\Automation;
use App\Support\StaffAlert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Renewal invoices, reminders and suspensions, as the settings say. Safe to
 * run as often as you like: each step is done once.
 */
class BillingAutomation
{
    /** An invoice that is longer overdue than this gets no first overdue email any more. */
    private const OVERDUE_EMAIL_DAYS = 7;

    /** A domain that ended longer ago than this can no longer be renewed in the usual way. */
    private const DOMAIN_LATE_DAYS = 30;

    public function __construct(
        private readonly ServiceRenewer $renewer,
        private readonly DomainOrderer $domains,
        private readonly ServiceManager $services,
        private readonly PaymentRecorder $payments,
        private readonly CreditLedger $credits,
    ) {}

    /** @return array<string, int> how many of each were done */
    public function run(): array
    {
        return [
            'hosting_invoices' => $this->renewServices(),
            'domain_invoices' => $this->renewDomains(),
            'reminders' => $this->remind(),
            'overdue' => $this->overdue(),
            'suspended' => $this->suspend(),
            'to_terminate' => $this->terminateList(),
        ];
    }

    private function renewServices(): int
    {
        $count = 0;
        Service::query()->whereIn('status', [ServiceStatus::Active, ServiceStatus::Suspended])
            ->where('next_due_at', '<=', now()->addDays(Automation::renewDays()))
            ->whereDoesntHave('orderItems', fn (Builder $query) => $query->where('kind', OrderItemKind::Renewal)->tap(OrderItem::open(...)))
            ->chunkById(100, function ($services) use (&$count): void {
                foreach ($services as $service) {
                    $count += $this->attempt(fn () => $this->withCredit($this->renewer->invoice($service)));
                }
            });

        return $count;
    }

    private function renewDomains(): int
    {
        $count = 0;
        $problems = [];
        Domain::query()->where('auto_renew', true)->whereIn('status', [DomainStatus::Active, DomainStatus::Expired])
            ->whereBetween('expires_at', [now()->subDays(self::DOMAIN_LATE_DAYS), now()->addDays(Automation::domainRenewDays())])
            ->with('tld')
            ->chunkById(100, function ($domains) use (&$count, &$problems): void {
                foreach ($domains as $domain) {
                    if ($this->domains->openRenewal($domain) !== null) {
                        continue;
                    }
                    if (! isset($this->domains->renewals($domain)[1])) {
                        // Told once for each end date.
                        if (Cache::add("automation:domain:{$domain->id}:{$domain->expires_at?->timestamp}", true, now()->addDays(60))) {
                            $problems[] = $domain->name;
                        }

                        continue;
                    }
                    $count += $this->attempt(fn () => $this->withCredit($this->domains->renew($domain, 1, null)));
                }
            });
        if ($problems !== []) {
            StaffAlert::send(new AutomationNeedsAttention('Domains that cannot be renewed by themselves', [
                'Automatic renewal is on for these domains, but there is no renewal price or no rate for their currency, or the ending is not sold: '.implode(', ', $problems).'.',
                'Add the price under Domain prices, or tell the customer.',
            ], route('admin.tlds.index')));
        }

        return $count;
    }

    /** A renewal uses what the customer has with us, so nothing stops while there is credit. */
    private function withCredit(?Invoice $invoice): bool
    {
        if ($invoice !== null && $invoice->balance() > 0 && $this->credits->balance($invoice->user, $invoice->currency) > 0) {
            $this->attempt(function () use ($invoice): bool {
                $this->payments->payWithCredit($invoice);

                return true;
            });
        }

        return $invoice !== null;
    }

    /** Before the due date, on the days from the settings. */
    private function remind(): int
    {
        $days = Automation::reminderDays();
        if ($days === []) {
            return 0;
        }
        $count = 0;
        $this->unpaid()->whereBetween('due_at', [now(), now()->addDays($days[0])])
            ->chunkById(100, function ($invoices) use ($days, &$count): void {
                foreach ($invoices as $invoice) {
                    $left = now()->diffInDays($invoice->due_at);
                    // The smallest step that has come; one email, also when a step was missed.
                    $step = collect($days)->filter(fn (int $day) => $left <= $day)->min();
                    // An invoice made on that day (usually: due in 7 days) was just sent.
                    if ($step === null || $invoice->created_at->addHour()->greaterThan($invoice->due_at?->subDays($step))) {
                        continue;
                    }
                    if ($this->noteOnce($invoice, "before-{$step}")) {
                        $invoice->user->notify(new InvoiceReminder($invoice, false));
                        $count++;
                    }
                }
            });

        return $count;
    }

    private function overdue(): int
    {
        $count = 0;
        $this->unpaid()->whereBetween('due_at', [now()->subDays(self::OVERDUE_EMAIL_DAYS), now()])
            ->chunkById(100, function ($invoices) use (&$count): void {
                foreach ($invoices as $invoice) {
                    if ($this->noteOnce($invoice, 'overdue')) {
                        $invoice->user->notify(new InvoiceReminder($invoice, true));
                        $count++;
                    }
                }
            });

        return $count;
    }

    private function suspend(): int
    {
        $days = Automation::suspendDays();
        if ($days === null) {
            return 0;
        }
        $count = 0;
        $this->unpaid()->where('due_at', '<=', now()->subDays($days))
            ->whereDoesntHave('notices', fn (Builder $query) => $query->where('kind', 'suspended'))
            ->whereHas('order.items', fn (Builder $query) => $query->where('kind', OrderItemKind::Renewal))
            ->with('order.items.service')
            ->chunkById(100, function ($invoices) use (&$count): void {
                foreach ($invoices as $invoice) {
                    foreach ($invoice->order->items ?? [] as $item) {
                        $service = $item->service;
                        // One that the staff restored stays open: this happens once an invoice.
                        if ($item->kind === OrderItemKind::Renewal && $service?->status === ServiceStatus::Active) {
                            $count += $this->attempt(function () use ($service, $invoice): bool {
                                $this->services->suspendForInvoice($service, $invoice);

                                return true;
                            });
                        }
                    }
                    // Not when dPanel failed: then it is tried again in the next run.
                    if ($invoice->order?->items->every(fn (OrderItem $item) => $item->service?->status !== ServiceStatus::Active) ?? true) {
                        $this->noteOnce($invoice, 'suspended');
                    }
                }
            });

        return $count;
    }

    /** Hosting that has long been suspended for an unpaid invoice. A person decides, never this. */
    private function terminateList(): int
    {
        $new = [];
        Service::query()->tap(Service::toTerminate(...))->with('suspendedFor', 'user')->get()
            ->each(function (Service $service) use (&$new): void {
                if ($service->suspendedFor !== null && $this->noteOnce($service->suspendedFor, 'terminate')) {
                    $new[] = "{$service->plan_name} of {$service->user->name} ({$service->user->email})";
                }
            });
        if ($new !== []) {
            StaffAlert::send(new AutomationNeedsAttention('Hosting to terminate: '.count($new), [
                'These accounts have been suspended for an unpaid invoice for '.Automation::terminateDays().' days or more: '.implode('; ', $new).'.',
                'Nothing is terminated by itself. Terminate them, or contact the customer.',
            ], route('admin.services.index', ['filter' => 'terminate'])));
        }

        return count($new);
    }

    /** @return Builder<Invoice> unpaid, without a payment that the staff still have to check */
    private function unpaid(): Builder
    {
        return Invoice::query()->where('status', InvoiceStatus::Unpaid)->whereNotNull('due_at')->with('user')
            ->whereDoesntHave('payments', fn (Builder $query) => $query->where('status', PaymentStatus::Review));
    }

    /** True for the first caller only, also when two runs overlap. */
    private function noteOnce(Invoice $invoice, string $kind): bool
    {
        return InvoiceNotice::query()->insertOrIgnore(['invoice_id' => $invoice->id, 'kind' => $kind, 'created_at' => now()]) === 1;
    }

    /** One customer's problem must not stop the others. dPanel is tried again in the next run. */
    private function attempt(callable $step): int
    {
        try {
            return $step() ? 1 : 0;
        } catch (BillingException) {
            return 0;
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
