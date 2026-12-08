<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\RefundTo;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Notifications\PaymentRefunded;
use App\Services\Payments\GatewayException;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\RefundingGateway;
use App\Services\Payments\RefundResult;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gives money of a payment back. The amount is set aside before the gateway is
 * asked, so it can never go back twice. What was bought with it stays as it is:
 * closing hosting is for the staff to decide.
 */
class Refunder
{
    public function __construct(private readonly GatewayManager $gateways, private readonly CreditLedger $credits) {}

    /** @return list<RefundTo> where money of this payment can go */
    public function ways(Payment $payment): array
    {
        if ($payment->status !== PaymentStatus::Completed || $payment->refunded >= $payment->amount) {
            return [];
        }
        // Credit that was used is not money that came in.
        if ($payment->gateway === PaymentRecorder::CREDIT) {
            return [RefundTo::Credit];
        }

        return $this->gateway($payment)?->canRefund($payment) ? [RefundTo::Gateway, RefundTo::Credit, RefundTo::Outside] : [RefundTo::Credit, RefundTo::Outside];
    }

    public function refund(Payment $payment, User $staff, int $amount, RefundTo $to, ?string $reason): Refund
    {
        $refund = DB::transaction(function () use ($payment, $staff, $amount, $to, $reason): Refund {
            [$invoice, $payment] = $this->locked($payment);
            if (! in_array($to, $this->ways($payment), true)) {
                throw new BillingException(__('This payment cannot be refunded that way.'));
            }
            if ($amount < 1 || $amount > $payment->amount - $payment->refunded) {
                throw new BillingException(__('At most :amount can still be refunded.', ['amount' => Money::format($payment->amount - $payment->refunded, $payment->currency)]));
            }
            $payment->update(['refunded' => $payment->refunded + $amount]);
            $refund = $payment->refunds()->create([
                'to' => $to, 'status' => RefundStatus::Pending, 'amount' => $amount, 'reference' => (string) Str::ulid(), 'reason' => $reason, 'created_by' => $staff->id,
            ]);
            if ($to === RefundTo::Credit) {
                $this->credits->change($invoice->user, $payment->currency, $amount, "Refund of invoice {$invoice->number}", $staff, $payment);
            }
            if ($to !== RefundTo::Gateway) {
                $this->complete($invoice, $refund);
            }

            return $refund;
        });

        return $to === RefundTo::Gateway ? $this->ask($payment, $refund) : $refund;
    }

    /** The staff looked at the gateway themselves. */
    public function decide(Refund $refund, bool $wasDone): void
    {
        $this->settle($refund, $wasDone ? RefundResult::done((string) $refund->external_id) : RefundResult::refused(__('Not done at the gateway.')), mustBeOpen: true);
    }

    private function ask(Payment $payment, Refund $refund): Refund
    {
        $gateway = $this->gateway($payment);
        try {
            $result = $gateway === null
                ? RefundResult::refused('This gateway cannot send money back.')
                : $gateway->refund($payment, $refund, $this->gateways->setting($payment->gateway));
        } catch (GatewayException $e) {
            $result = RefundResult::pending(null, $e->getMessage().' Look at the gateway whether it was done.');
        }

        return $this->settle($refund, $result);
    }

    private function settle(Refund $refund, RefundResult $result, bool $mustBeOpen = false): Refund
    {
        return DB::transaction(function () use ($refund, $result, $mustBeOpen): Refund {
            [$invoice, $payment] = $this->locked($refund->payment);
            $refund = Refund::query()->lockForUpdate()->findOrFail($refund->id);
            if ($refund->status !== RefundStatus::Pending) {
                return $mustBeOpen ? throw new BillingException(__('This refund has already been decided.')) : $refund;
            }
            $refund->fill(['external_id' => $result->externalId ?: $refund->external_id, 'problem' => $result->problem === null ? null : mb_substr($result->problem, 0, 500)])->save();
            if ($result->status === RefundStatus::Completed) {
                $this->complete($invoice, $refund);
            } elseif ($result->status === RefundStatus::Failed) {
                $refund->update(['status' => RefundStatus::Failed]);
                $payment->update(['refunded' => $payment->refunded - $refund->amount]);
            }

            return $refund;
        });
    }

    private function complete(Invoice $invoice, Refund $refund): void
    {
        $refund->update(['status' => RefundStatus::Completed, 'completed_at' => now()]);
        $isWaiting = Refund::query()->where('status', RefundStatus::Pending)->whereHas('payment', fn ($query) => $query->where('invoice_id', $invoice->id))->exists();
        if ($invoice->status === InvoiceStatus::Paid && ! $isWaiting && $invoice->paidAmount() === 0) {
            $invoice->update(['status' => InvoiceStatus::Refunded]);
        }
        $invoice->user->notify(new PaymentRefunded($invoice, $refund));
    }

    private function gateway(Payment $payment): ?RefundingGateway
    {
        $gateway = $this->gateways->online($payment->gateway);

        return $gateway instanceof RefundingGateway ? $gateway : null;
    }

    /** @return array{Invoice, Payment} the customer is locked first, as CreditLedger wants */
    private function locked(Payment $payment): array
    {
        $this->credits->lock($payment->invoice->user_id);

        return [Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id), Payment::query()->lockForUpdate()->findOrFail($payment->id)];
    }
}
