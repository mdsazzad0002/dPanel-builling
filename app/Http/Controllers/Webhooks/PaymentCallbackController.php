<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payments\GatewayException;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\PaymentChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Nothing in these requests is believed; they only say which payment to ask the gateway about. */
class PaymentCallbackController extends Controller
{
    /** The customer's browser comes back from the gateway. */
    public function back(Request $request, string $reference, PaymentChecker $checker): RedirectResponse
    {
        $payment = Payment::query()->where('reference', $reference)->firstOrFail();

        try {
            $payment = $checker->check($payment);
        } catch (GatewayException $e) {
            // The webhook or the schedule will find out.
            report($e);
        }

        $result = $payment->status === PaymentStatus::Pending && $request->query('cancelled') !== null ? 'cancelled' : $payment->status->value;

        return redirect()->route('invoices.show', ['invoice' => $payment->invoice_id, 'payment' => $result], 303);
    }

    public function webhook(Request $request, string $gateway, GatewayManager $gateways, PaymentChecker $checker): Response
    {
        $online = $gateways->online($gateway) ?? abort(404);
        $reference = $online->webhookReference($request);
        $payment = $reference === null ? null : Payment::query()->where('gateway', $gateway)
            ->where(fn ($query) => $query->where('reference', $reference)->orWhere('external_id', $reference))->first();

        if ($payment !== null) {
            try {
                $checker->check($payment);
            } catch (GatewayException $e) {
                report($e);

                // So the gateway sends it again.
                return response('', 503);
            }
        }

        return response()->noContent();
    }
}
