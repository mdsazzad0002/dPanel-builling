<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Models\ClientProfile;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;

/** Writes the invoice of an order. Call it in the transaction that makes the order. */
class InvoiceMaker
{
    public const DUE_DAYS = 7;

    public function __construct(private readonly OrderFulfiller $fulfiller) {}

    /**
     * @param  list<array{description: string, amount: int}>  $lines
     * @param  array<string, string|null>  $details  billing details
     * @param  CarbonImmutable|null  $latest  it is due then at the latest
     */
    public function make(User $user, Order $order, Quote $quote, array $lines, array $details, ?CarbonImmutable $latest = null): Invoice
    {
        $due = CarbonImmutable::now()->addDays((int) Setting::read('invoice_due_days', (string) self::DUE_DAYS));
        $invoice = $user->invoices()->create([
            'order_id' => $order->id,
            'status' => InvoiceStatus::Unpaid,
            'currency' => $order->currency,
            'subtotal' => $quote->subtotal,
            'discount' => $quote->discount,
            'tax_name' => $quote->taxName,
            'tax_rate' => $quote->taxRate,
            'tax' => $quote->tax,
            'total' => $quote->total,
            'seller' => [
                'name' => Setting::read('company_name', (string) config('app.name')),
                'address' => Setting::read('company_address'),
                'tax_number' => Setting::read('company_tax_number'),
            ],
            'client' => ['name' => $user->name, 'email' => $user->email, ...array_fill_keys(ClientProfile::FIELDS, null), ...$details],
            'due_at' => $latest !== null && $latest->lessThan($due) ? $latest : $due,
        ]);
        $invoice->update(['number' => Setting::read('invoice_prefix', 'INV-').str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT)]);
        $invoice->items()->createMany($lines);

        if ($quote->total === 0) {
            $invoice->update(['status' => InvoiceStatus::Paid, 'paid_at' => now()]);
            $this->fulfiller->paid($order);
        }

        return $invoice;
    }
}
