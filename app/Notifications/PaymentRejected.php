<?php

namespace App\Notifications;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentRejected extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Invoice $invoice, public readonly ?string $reason)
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
        $mail = (new MailMessage)->subject("Your payment for invoice {$this->invoice->number} was not accepted")
            ->line('We could not confirm your payment, so the invoice is still open.');
        if ($this->reason !== null) {
            $mail->line($this->reason);
        }

        return $mail->action('Open invoice', route('invoices.show', $this->invoice));
    }
}
