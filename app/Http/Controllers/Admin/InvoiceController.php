<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PresentsInvoices;
use App\Concerns\ReadsListQuery;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Billing\BillingException;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\PaymentRecorder;
use App\Services\Billing\Refunder;
use App\Services\Domains\RegistrarManager;
use App\Services\Payments\GatewayManager;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    use PresentsInvoices, ReadsListQuery;

    private const FILTERS = ['review', 'unpaid', 'overdue', 'paid', 'refunded', 'cancelled'];

    public function index(Request $request): Response
    {
        $list = $this->listQuery($request, self::FILTERS, ['created_at', 'due_at']);
        $filtered = fn (string $filter) => Invoice::query()
            ->when($filter === 'review', Invoice::toCheck(...))
            ->when($filter === 'overdue', fn (Builder $query) => $query->where('status', InvoiceStatus::Unpaid)->where('due_at', '<', now()))
            ->when(InvoiceStatus::tryFrom($filter), fn (Builder $query, InvoiceStatus $status) => $query->where('status', $status));

        $invoices = $filtered($list['filter'])->with('user')
            ->withExists(['payments as in_review' => fn (Builder $query) => $query->where('status', PaymentStatus::Review)])
            ->tap(fn (Builder $query) => $this->searchWithCustomer($query, ['number'], $list['search']))
            ->tap(fn (Builder $query) => $this->sortList($query, $list))
            ->paginate(30)->withQueryString();

        return Inertia::render('admin/invoices/Index', [
            'invoices' => $invoices->through(fn (Invoice $invoice) => [
                ...$this->invoiceRow($invoice),
                'customer' => $invoice->user->only(['name', 'email']),
                'in_review' => (bool) $invoice->getAttribute('in_review'),
            ]),
            'list' => $list,
            'counts' => collect(['', ...self::FILTERS])->mapWithKeys(fn (string $filter) => [$filter => $filtered($filter)->count()]),
        ]);
    }

    public function show(Invoice $invoice, GatewayManager $gateways, RegistrarManager $registrars, Refunder $refunder): Response
    {
        $invoice->load(['items', 'order.items.server', 'order.domainOrders', 'payments.refunds']);
        $names = array_map(fn ($gateway) => $gateway->name(), $gateways->all()) + [PaymentRecorder::CREDIT => 'Account credit'];

        return Inertia::render('admin/invoices/Show', [
            'invoice' => $this->invoiceDetails($invoice),
            'customer_id' => $invoice->user_id,
            'coupon' => $invoice->order?->coupon_code,
            'order_items' => $invoice->order?->items->map(fn (OrderItem $item) => [
                ...$item->only(['id', 'plan_name', 'package_slug', 'cycle']), 'server' => $item->server?->name,
            ]) ?? [],
            'domain_orders' => $invoice->order?->domainOrders->map(fn (DomainOrder $item) => [
                ...$item->only(['id', 'domain_id', 'name', 'years']),
                'action' => $item->action->label(),
                'registrar' => ($registrars->all()[$item->registrar] ?? null)?->name() ?? $item->registrar,
            ]) ?? [],
            'payments' => $invoice->payments->sortByDesc('id')->values()->map(fn (Payment $payment) => [
                ...$payment->only(['id', 'gateway', 'status', 'amount', 'refunded', 'currency', 'reference', 'transaction_id', 'customer_reference', 'note']),
                'gateway_name' => $names[$payment->gateway] ?? $payment->gateway,
                'refund_ways' => $refunder->ways($payment),
                'refund_input' => Money::toDecimal($payment->amount - $payment->refunded),
                'refunds' => $payment->refunds->map(fn (Refund $refund) => [
                    ...$refund->only(['id', 'to', 'status', 'amount', 'reason', 'problem', 'external_id']), 'created_at' => $refund->created_at->toIso8601String(),
                ]),
                'amount_input' => Money::toDecimal($payment->amount),
                'created_at' => $payment->created_at->toIso8601String(),
            ]),
            'balance_input' => Money::toDecimal($invoice->balance()),
        ]);
    }

    public function pdf(Invoice $invoice, InvoicePdf $pdf): HttpResponse
    {
        return $this->pdfResponse($invoice, $pdf);
    }

    public function cancel(Invoice $invoice, PaymentRecorder $recorder): RedirectResponse
    {
        try {
            $recorder->cancel($invoice);
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['payment' => $e->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invoice cancelled.')]);

        return to_route('admin.invoices.show', $invoice);
    }
}
