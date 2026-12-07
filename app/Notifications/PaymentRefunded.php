<?php

namespace App\Notifications;

use App\Enums\RefundTo;
use App\Models\Invoice;
use App\Models\Refund;
use App\Support\EmailTemplates;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentRefunded extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Invoice $invoice, public readonly Refund $refund)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailTemplates::mail('payment_refunded', [
            ...EmailTemplates::invoice($this->invoice),
            'amount' => Money::format($this->refund->amount, $this->refund->payment->currency),
            'where' => match ($this->refund->to) {
                RefundTo::Credit => 'It is now credit in your account. You can use it for another invoice.',
                RefundTo::Gateway => 'It goes back the way you paid. This can take some days.',
                RefundTo::Outside => 'We have sent it to you.',
            },
            'reason' => $this->refund->reason,
        ], ['Open invoice', route('invoices.show', $this->invoice)]);
    }
}
