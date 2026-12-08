<?php

namespace App\Services\Billing;

use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use App\Enums\ServiceStatus;
use App\Models\ClientProfile;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Notifications\InvoiceCreated;
use App\Services\Provisioning\ServiceManager;
use Illuminate\Support\Facades\DB;

/** The invoice for the next cycle of hosting, due on the day the paid time ends. */
class ServiceRenewer
{
    public function __construct(private readonly InvoiceMaker $invoices, private readonly ServiceManager $services) {}

    /** Null when it needs none now: one is open already, or the service has no paid time. */
    public function invoice(Service $service): ?Invoice
    {
        $invoice = DB::transaction(function () use ($service): ?Invoice {
            $user = User::query()->lockForUpdate()->findOrFail($service->user_id);
            $service = Service::query()->lockForUpdate()->findOrFail($service->id);
            $due = $service->next_due_at;
            if ($due === null || ! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true) || $this->services->openRenewal($service) !== null) {
                return null;
            }
            $until = $due->addMonthsNoOverflow($service->cycle->months());
            $quote = Quote::of($service->amount, $service->currency, $user->profile?->country);

            $order = $user->orders()->create(['status' => OrderStatus::Pending, 'currency' => $service->currency, 'total' => $quote->total]);
            $order->items()->create([
                'kind' => OrderItemKind::Renewal,
                'service_id' => $service->id,
                'plan_id' => $service->plan_id,
                'server_id' => $service->server_id,
                'plan_name' => $service->plan_name,
                'package_slug' => $service->package_slug,
                'cycle' => $service->cycle,
                'amount' => $service->amount,
            ]);
            $invoice = $this->invoices->make($user, $order, $quote, [[
                'description' => "Hosting {$service->plan_name}, {$due->toFormattedDateString()} to {$until->toFormattedDateString()}",
                'amount' => $quote->subtotal,
            ]], $user->profile?->only(ClientProfile::FIELDS) ?? []);
            // Due when the paid time ends, also when that is after the usual days to pay.
            $invoice->update(['due_at' => $due->greaterThan(now()) ? $due : now()]);

            return $invoice;
        });
        $invoice?->user->notify(new InvoiceCreated($invoice));

        return $invoice;
    }
}
