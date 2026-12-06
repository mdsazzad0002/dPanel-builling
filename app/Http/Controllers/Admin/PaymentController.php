<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\BillingException;
use App\Services\Billing\PaymentRecorder;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentRecorder $recorder) {}

    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', ...$this->money()],
            'transaction_id' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->done($invoice->id, __('Payment recorded.'), fn () => $this->recorder->record(
            $invoice, $request->user(), Money::toMinor($data['amount']), $data['transaction_id'] ?? null, $data['note'] ?? null,
        ));
    }

    public function approve(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['amount' => ['nullable', ...$this->money()]]);
        $amount = isset($data['amount']) ? Money::toMinor($data['amount']) : null;

        return $this->done($payment->invoice_id, __('Payment approved.'), fn () => $this->recorder->approve($payment, $request->user(), $amount));
    }

    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->done($payment->invoice_id, __('Payment rejected.'), fn () => $this->recorder->reject($payment, $request->user(), $data['note'] ?? null));
    }

    /** @return list<mixed> */
    private function money(): array
    {
        return ['bail', 'string', 'regex:'.Money::PATTERN, function (string $attribute, string $value, Closure $fail): void {
            if (Money::toMinor($value) === 0) {
                $fail(__('The amount must be more than zero.'));
            }
        }];
    }

    /** @param callable(): void $action */
    private function done(int $invoiceId, string $message, callable $action): RedirectResponse
    {
        try {
            $action();
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['payment' => $e->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.invoices.show', $invoiceId);
    }
}
