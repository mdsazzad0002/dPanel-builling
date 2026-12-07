<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RefundStatus;
use App\Enums\RefundTo;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Billing\BillingException;
use App\Services\Billing\Refunder;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class RefundController extends Controller
{
    public function __construct(private readonly Refunder $refunder) {}

    public function store(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:'.$payment->currency->pattern()],
            'to' => ['required', Rule::enum(RefundTo::class)],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        try {
            $refund = $this->refunder->refund($payment, $request->user(), Money::toMinor($data['amount']), RefundTo::from($data['to']), $data['reason'] ?? null);
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return $this->done($payment, match ($refund->status) {
            RefundStatus::Completed => ['success', __('Refunded.')],
            RefundStatus::Pending => ['info', __('The refund is not certain yet. Look at the invoice.')],
            RefundStatus::Failed => ['error', __('The gateway did not refund it: :reason', ['reason' => $refund->problem])],
        });
    }

    public function decide(Request $request, Refund $refund): RedirectResponse
    {
        $wasDone = (bool) $request->validate(['done' => ['required', 'boolean']])['done'];
        try {
            $this->refunder->decide($refund, $wasDone);
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['payment' => $e->getMessage()]);
        }

        return $this->done($refund->payment, ['success', __('Saved.')]);
    }

    /** @param array{string, string} $toast */
    private function done(Payment $payment, array $toast): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $toast[0], 'message' => $toast[1]]);

        return to_route('admin.invoices.show', $payment->invoice_id);
    }
}
