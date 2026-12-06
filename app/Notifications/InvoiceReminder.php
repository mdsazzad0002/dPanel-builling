<?php

namespace App\Notifications;

use App\Enums\InvoiceStatus;
use App\Enums\OrderItemKind;
use App\Models\Invoice;
use App\Support\Automation;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Before the due date, or once it has passed. */
class InvoiceReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Invoice $invoice, public readonly bool $isOverdue)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Paid in the meantime: then it would only confuse. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->invoice->refresh()->status === InvoiceStatus::Unpaid;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $values = EmailTemplates::invoice($this->invoice);
        $days = Automation::suspendDays();
        $hasHosting = $this->invoice->order?->items()->where('kind', OrderItemKind::Renewal)->exists() ?? false;
        $values['suspend_date'] = $days !== null && $hasHosting ? $this->invoice->due_at?->addDays($days)->toFormattedDateString() : null;

        return EmailTemplates::mail($this->isOverdue ? 'invoice_overdue' : 'invoice_reminder', $values, ['Pay invoice', route('invoices.show', $this->invoice)]);
    }
}
