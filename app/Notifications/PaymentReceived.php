<?php

namespace App\Notifications;

use App\Models\Invoice;
use App\Models\Payment;
use App\Support\EmailTemplates;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Invoice $invoice, public readonly Payment $payment)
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
        return EmailTemplates::mail('payment_received', [
            ...EmailTemplates::invoice($this->invoice),
            'amount' => Money::format($this->payment->amount, $this->payment->currency),
        ], ['Open invoice', route('invoices.show', $this->invoice)]);
    }
}
