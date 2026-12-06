<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PresentsInvoices;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\Billing\BillingException;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\PaymentRecorder;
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
    use PresentsInvoices;

    private const FILTERS = ['review', 'unpaid', 'overdue', 'paid', 'cancelled'];

    public function index(Request $request): Response
    {
        $filter = $request->string('filter')->toString();
        $search = $request->string('search')->trim()->toString();
        $inReview = fn (Builder $query) => $query->where('status', PaymentStatus::Review);

        $invoices = Invoice::query()->with('user')
            ->when($filter === 'review', fn (Builder $query) => $query->whereHas('payments', $inReview))
            ->when($filter === 'overdue', fn (Builder $query) => $query->where('status', InvoiceStatus::Unpaid)->where('due_at', '<', now()))
            ->when(InvoiceStatus::tryFrom($filter), fn (Builder $query, InvoiceStatus $status) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $query) => $query->where('number', 'like', $like)
                    ->orWhereHas('user', fn (Builder $query) => $query->where('email', 'like', $like)->orWhere('name', 'like', $like)));
            })
            ->latest('id')->paginate(30)->withQueryString();

        return Inertia::render('admin/invoices/Index', [
            'invoices' => $invoices->through(fn (Invoice $invoice) => [...$this->invoiceRow($invoice), 'customer' => $invoice->user->only(['name', 'email'])]),
            'filter' => in_array($filter, self::FILTERS, true) ? $filter : '',
            'filters' => self::FILTERS,
            'search' => $search,
            'review_count' => Invoice::query()->whereHas('payments', $inReview)->count(),
        ]);
    }

    public function show(Invoice $invoice, GatewayManager $gateways, RegistrarManager $registrars): Response
    {
        $invoice->load(['items', 'order.items.server', 'order.domainOrders', 'payments']);
        $names = array_map(fn ($gateway) => $gateway->name(), $gateways->all());

        return Inertia::render('admin/invoices/Show', [
            'invoice' => $this->invoiceDetails($invoice),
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
                ...$payment->only(['id', 'gateway', 'status', 'amount', 'currency', 'reference', 'transaction_id', 'customer_reference', 'note']),
                'gateway_name' => $names[$payment->gateway] ?? $payment->gateway,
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
