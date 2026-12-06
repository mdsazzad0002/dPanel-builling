<?php

namespace App\Notifications;

use App\Models\Invoice;
use App\Models\Payment;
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
        $amount = Money::format($this->payment->amount, $this->payment->currency);
        $mail = (new MailMessage)->subject("Payment received for invoice {$this->invoice->number}")->line("We received {$amount}. Thank you.");
        if ($this->invoice->balance() > 0) {
            $mail->line('Still to be paid: '.Money::format($this->invoice->balance(), $this->invoice->currency).'.');
        }

        return $mail->action('Open invoice', route('invoices.show', $this->invoice));
    }
}
