<?php

namespace App\Http\Controllers\Client;

use App\Concerns\PresentsInvoices;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\BillingException;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\PaymentRecorder;
use App\Services\Payments\GatewayException;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\OnlineGateway;
use App\Services\Payments\PaymentGateway;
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
    use PresentsInvoices;

    public function index(Request $request): Response
    {
        return Inertia::render('client/invoices/Index', [
            'invoices' => $request->user()->invoices()->latest('id')->paginate(20)->through($this->invoiceRow(...)),
        ]);
    }

    public function show(Request $request, int $invoice, GatewayManager $gateways): Response
    {
        $invoice = $this->own($request, $invoice);
        $payable = $invoice->balance() > 0 ? $gateways->usable($invoice->currency) : [];

        return Inertia::render('client/invoices/Show', [
            'invoice' => $this->invoiceDetails($invoice),
            // Tries that led to nothing say nothing to the customer.
            'payments' => $invoice->payments()->whereIn('status', [PaymentStatus::Completed, PaymentStatus::Review])->latest('id')->get()
                ->map(fn (Payment $payment) => [
                    ...$payment->only(['id', 'gateway', 'status', 'amount']),
                    'transaction_id' => $payment->transaction_id ?? $payment->customer_reference,
                    'created_at' => $payment->created_at->toIso8601String(),
                ]),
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
