<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentNeedsAttention;
use App\Notifications\PaymentReceived;
use App\Notifications\PaymentRejected;
use App\Services\Payments\GatewayResult;
use App\Support\Money;
use App\Support\StaffAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The only place where a payment or an invoice changes its status, except when
 * money goes back (Refunder). Every change locks the invoice first, so two
 * callbacks cannot both count.
 */
class PaymentRecorder
{
    public const MANUAL = 'manual';

    /** Not a gateway: what the customer already has with us. */
    public const CREDIT = 'credit';

    public function __construct(private readonly OrderFulfiller $fulfiller, private readonly CreditLedger $credits) {}

    /** A new try at a gateway, for all that is still to be paid. */
    public function start(Invoice $invoice, string $gateway): Payment
    {
        return DB::transaction(function () use ($invoice, $gateway): Payment {
            $invoice = $this->locked($invoice);
            $this->mustBePayable($invoice);

            return $this->newPayment($invoice, ['gateway' => $gateway, 'amount' => $invoice->balance()]);
        });
    }

    /** Stores what the gateway itself says. Doing it twice changes nothing. */
    public function settle(Payment $payment, GatewayResult $result): Payment
    {
        return DB::transaction(function () use ($payment, $result): Payment {
            $invoice = $this->locked($payment->invoice);
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            // Final, or for the staff to decide. A failed one can still succeed: the customer tried again.
            if (in_array($payment->status, [PaymentStatus::Completed, PaymentStatus::Review], true) || $payment->decided_at !== null) {
                return $payment;
            }
            if ($result->transactionId !== null) {
                $payment->transaction_id = $result->transactionId;
            }

            if ($result->status === PaymentStatus::Pending) {
                $payment->save();

                return $payment;
            }
            if ($result->status === PaymentStatus::Failed) {
                $payment->fill(['status' => PaymentStatus::Failed, 'note' => $result->note])->save();

                return $payment;
            }

            $problem = $result->note;
            if ($result->currency !== $payment->currency->value || $result->amount !== $payment->amount) {
                $problem = 'The gateway reports '.$result->currency.' '.Money::toDecimal((int) $result->amount)
                    .' instead of '.$payment->currency->value.' '.Money::toDecimal($payment->amount).'.';
                if ($result->currency === $payment->currency->value) {
                    $payment->amount = (int) $result->amount;
                }
            } elseif ($result->status === PaymentStatus::Completed) {
                $this->complete($invoice, $payment);

                return $payment;
            }

            $payment->fill(['status' => PaymentStatus::Review, 'note' => $problem])->save();
            $this->tellStaff($invoice, (string) $problem);

            return $payment;
        });
    }

    /** A customer says they have paid by hand. */
    public function claim(Invoice $invoice, string $customerReference): Payment
    {
        return DB::transaction(function () use ($invoice, $customerReference): Payment {
            $invoice = $this->locked($invoice);
            $this->mustBePayable($invoice);
            $payment = $this->newPayment($invoice, [
                'gateway' => self::MANUAL,
                'amount' => $invoice->balance(),
                'customer_reference' => $customerReference,
                'status' => PaymentStatus::Review,
            ]);
            $this->tellStaff($invoice, "The customer says they have paid. Transaction: {$customerReference}");

            return $payment;
        });
    }

    /** @param int|null $amount what really arrived; only for manual payments */
    public function approve(Payment $payment, User $staff, ?int $amount = null): void
    {
        DB::transaction(function () use ($payment, $staff, $amount): void {
            $invoice = $this->locked($payment->invoice);
            $payment = $this->lockedForDecision($payment);
            if ($payment->gateway === self::MANUAL) {
                $payment->amount = $amount ?? $payment->amount;
                $payment->transaction_id = $payment->customer_reference;
                $this->mustBeNewTransaction($payment->transaction_id);
            }
            $payment->fill(['decided_by' => $staff->id, 'decided_at' => now()]);
            $this->complete($invoice, $payment);
        });
    }

    public function reject(Payment $payment, User $staff, ?string $note): void
    {
        DB::transaction(function () use ($payment, $staff, $note): void {
            $invoice = $this->locked($payment->invoice);
            $payment = $this->lockedForDecision($payment);
            $payment->fill(['status' => PaymentStatus::Failed, 'decided_by' => $staff->id, 'decided_at' => now(), 'note' => $note ?? $payment->note])->save();
            $invoice->user->notify(new PaymentRejected($invoice, $note));
        });
    }

    /** Money the staff received themselves. */
    public function record(Invoice $invoice, User $staff, int $amount, ?string $transactionId, ?string $note): void
    {
        DB::transaction(function () use ($invoice, $staff, $amount, $transactionId, $note): void {
            $invoice = $this->locked($invoice);
            $this->mustBePayable($invoice);
            if ($amount > $invoice->balance()) {
                throw new BillingException(__('That is more than is still to be paid.'));
            }
            $this->mustBeNewTransaction($transactionId);
            $this->complete($invoice, $this->newPayment($invoice, [
                'gateway' => self::MANUAL,
                'amount' => $amount,
                'transaction_id' => $transactionId,
                'note' => $note,
                'decided_by' => $staff->id,
                'decided_at' => now(),
            ]));
        });
    }

    /** As much of it as the customer has. */
    public function payWithCredit(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $user = $this->credits->lock($invoice->user_id);
            $invoice = $this->locked($invoice);
            $this->mustBePayable($invoice);
            $amount = min($invoice->balance(), $this->credits->balance($user, $invoice->currency));
            if ($amount < 1) {
                throw new BillingException(__('There is no credit in this currency.'));
            }
            $payment = $this->newPayment($invoice, ['gateway' => self::CREDIT, 'amount' => $amount]);
            $this->credits->change($user, $invoice->currency, -$amount, "Invoice {$invoice->number}", payment: $payment);
            $this->complete($invoice, $payment);
        });
    }

    public function cancel(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $invoice = $this->locked($invoice);
            if ($invoice->status !== InvoiceStatus::Unpaid) {
                throw new BillingException(__('Only an unpaid invoice can be cancelled.'));
            }
            $hasMoney = $invoice->payments()->where(fn ($query) => $query
                ->where('status', PaymentStatus::Review)
                ->orWhere(fn ($query) => $query->where('status', PaymentStatus::Completed)->whereColumn('refunded', '<', 'amount'))
                ->orWhere(fn ($query) => $query->where('status', PaymentStatus::Pending)->whereNotNull('transaction_id')))->exists();
            if ($hasMoney) {
                throw new BillingException(__('There is a payment on this invoice, so it cannot be cancelled.'));
            }
            $invoice->update(['status' => InvoiceStatus::Cancelled]);
            $invoice->order?->update(['status' => OrderStatus::Cancelled]);
        });
    }

    private function complete(Invoice $invoice, Payment $payment): void
    {
        $payment->fill(['status' => PaymentStatus::Completed, 'paid_at' => now()])->save();

        if ($invoice->status !== InvoiceStatus::Unpaid) {
            $this->tellStaff($invoice, "A payment arrived, but the invoice was already {$invoice->status->value}. The customer may need a refund.");

            return;
        }
        $paid = $invoice->paidAmount();
        if ($paid >= $invoice->total) {
            $invoice->update(['status' => InvoiceStatus::Paid, 'paid_at' => now()]);
            if ($invoice->order !== null) {
                $this->fulfiller->paid($invoice->order);
            }
            if ($paid > $invoice->total) {
                $this->tellStaff($invoice, 'The customer paid more than the total and may need a refund.');
            }
        }
        $invoice->user->notify(new PaymentReceived($invoice, $payment));
    }

    private function locked(Invoice $invoice): Invoice
    {
        return Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
    }

    private function lockedForDecision(Payment $payment): Payment
    {
        $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

        return $payment->status === PaymentStatus::Review ? $payment : throw new BillingException(__('This payment has already been decided.'));
    }

    private function mustBePayable(Invoice $invoice): void
    {
        if ($invoice->status !== InvoiceStatus::Unpaid) {
            throw new BillingException(__('This invoice does not need a payment.'));
        }
        if ($invoice->payments()->where('status', PaymentStatus::Review)->exists()) {
            throw new BillingException(__('A payment for this invoice is already being checked.'));
        }
    }

    private function mustBeNewTransaction(?string $transactionId): void
    {
        if ($transactionId !== null && Payment::query()->where('gateway', self::MANUAL)->where('transaction_id', $transactionId)->exists()) {
            throw new BillingException(__('This transaction ID has already been used for a payment.'));
        }
    }

    /** @param array<string, mixed> $values */
    private function newPayment(Invoice $invoice, array $values): Payment
    {
        return $invoice->payments()->create($values + [
            'reference' => (string) Str::ulid(),
            'currency' => $invoice->currency,
            'status' => PaymentStatus::Pending,
        ]);
    }

    private function tellStaff(Invoice $invoice, string $problem): void
    {
        StaffAlert::send(new PaymentNeedsAttention($invoice, $problem));
    }
}
