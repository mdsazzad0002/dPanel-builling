<?php

namespace App\Http\Controllers\Client;

use App\Concerns\PresentsInvoices;
use App\Concerns\ReadsListQuery;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\BillingException;
use App\Services\Billing\CreditLedger;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\PaymentRecorder;
use App\Services\Payments\GatewayException;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\OnlineGateway;
use App\Services\Payments\PaymentGateway;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** A customer's own invoices; someone else's is a 404. */
class InvoiceController extends Controller
{
    use PresentsInvoices, ReadsListQuery;

    private const FILTERS = ['unpaid', 'overdue', 'paid', 'refunded', 'cancelled'];

    public function index(Request $request, CreditLedger $credits): Response
    {
        $list = $this->listQuery($request, self::FILTERS, ['created_at', 'due_at']);
        $filtered = fn (string $filter) => $request->user()->invoices()
            ->when($filter === 'overdue', fn (Builder $query) => $query->where('status', InvoiceStatus::Unpaid)->where('due_at', '<', now()))
            ->when(InvoiceStatus::tryFrom($filter), fn (Builder $query, InvoiceStatus $status) => $query->where('status', $status));
        $invoices = $filtered($list['filter'])
            ->when($list['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('number', 'like', $this->like($list['search']))
                ->orWhereHas('items', fn (Builder $query) => $query->where('description', 'like', $this->like($list['search'])))))
            ->tap(fn ($query) => $this->sortList($query, $list));

        return Inertia::render('client/invoices/Index', [
            'invoices' => $invoices->paginate(20)->withQueryString()->through($this->invoiceRow(...)),
            'credit' => $credits->balances($request->user()),
            'list' => $list,
            'counts' => collect(['', ...self::FILTERS])->mapWithKeys(fn (string $filter) => [$filter => $filtered($filter)->count()]),
        ]);
    }

    public function show(Request $request, int $invoice, GatewayManager $gateways, CreditLedger $credits): Response
    {
        $invoice = $this->own($request, $invoice);
        $payable = $invoice->balance() > 0 ? $gateways->usable($invoice->currency) : [];

        return Inertia::render('client/invoices/Show', [
            'invoice' => $this->invoiceDetails($invoice),
            // Tries that led to nothing say nothing to the customer.
            'payments' => $invoice->payments()->whereIn('status', [PaymentStatus::Completed, PaymentStatus::Review])->latest('id')->get()
                ->map(fn (Payment $payment) => [
                    ...$payment->only(['id', 'gateway', 'status', 'amount', 'refunded']),
                    'transaction_id' => $payment->transaction_id ?? $payment->customer_reference,
                    'created_at' => $payment->created_at->toIso8601String(),
                ]),
            'credit' => $invoice->balance() > 0 ? max(0, $credits->balance($request->user(), $invoice->currency)) : 0,
            'gateways' => array_values(array_map(
                fn (PaymentGateway $gateway) => ['key' => $gateway->key(), 'name' => $gateway->name()],
                array_filter($payable, fn (PaymentGateway $gateway) => $gateway instanceof OnlineGateway),
            )),
            'manual_instructions' => isset($payable[PaymentRecorder::MANUAL]) ? $gateways->setting(PaymentRecorder::MANUAL)->value('instructions') : null,
            'result' => $request->query('payment'),
        ]);
    }

    public function pdf(Request $request, int $invoice, InvoicePdf $pdf): HttpResponse
    {
        return $this->pdfResponse($this->own($request, $invoice), $pdf);
    }

    public function pay(Request $request, int $invoice, string $gateway, GatewayManager $gateways, PaymentRecorder $recorder): BaseResponse
    {
        $invoice = $this->own($request, $invoice);
        $online = $gateways->usable($invoice->currency)[$gateway] ?? null;
        abort_unless($online instanceof OnlineGateway, 404);

        $payment = $this->orFail(fn () => $recorder->start($invoice, $gateway));
        try {
            $checkout = $online->start($payment, $gateways->setting($gateway));
        } catch (GatewayException $e) {
            report($e);
            throw ValidationException::withMessages(['payment' => __('This payment method does not work right now. Try another one, or try again later.')]);
        }
        $payment->update(['external_id' => $checkout->externalId]);

        return Inertia::location($checkout->url);
    }

    public function credit(Request $request, int $invoice, PaymentRecorder $recorder): RedirectResponse
    {
        $invoice = $this->own($request, $invoice);
        $this->orFail(fn () => $recorder->payWithCredit($invoice));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Paid with your credit.')]);

        return to_route('invoices.show', $invoice);
    }

    public function claim(Request $request, int $invoice, GatewayManager $gateways, PaymentRecorder $recorder): RedirectResponse
    {
        $invoice = $this->own($request, $invoice);
        abort_unless(isset($gateways->usable($invoice->currency)[PaymentRecorder::MANUAL]), 404);
        $data = $request->validate(['transaction' => ['required', 'string', 'max:100']]);

        $this->orFail(fn () => $recorder->claim($invoice, $data['transaction']));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Thank you. We will check your payment.')]);

        return to_route('invoices.show', $invoice);
    }

    public function cancel(Request $request, int $invoice, PaymentRecorder $recorder): RedirectResponse
    {
        $invoice = $this->own($request, $invoice);
        $this->orFail(fn () => $recorder->cancel($invoice));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Order cancelled.')]);

        return to_route('invoices.show', $invoice);
    }

    private function own(Request $request, int $invoice): Invoice
    {
        return $request->user()->invoices()->with('items')->findOrFail($invoice);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function orFail(callable $action): mixed
    {
        try {
            return $action();
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['payment' => $e->getMessage()]);
        }
    }
}
