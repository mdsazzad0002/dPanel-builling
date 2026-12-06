<?php

namespace App\Notifications;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvoiceCreated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Invoice $invoice)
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
        $total = Money::format($this->invoice->total, $this->invoice->currency);
        $mail = (new MailMessage)->subject("Invoice {$this->invoice->number}")->line('Thank you for your order.');

        return ($this->invoice->status === InvoiceStatus::Unpaid
            ? $mail->line("Please pay {$total} before {$this->invoice->due_at?->toFormattedDateString()}.")
            : $mail->line('There is nothing to pay.'))
            ->action('Open invoice', route('invoices.show', $this->invoice));
    }
}
