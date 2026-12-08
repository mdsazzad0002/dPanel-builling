<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketNeedsAnswer extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Ticket $ticket)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** What the customer typed is only in the subject: there it cannot become a link. */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("Ticket #{$this->ticket->id}: {$this->ticket->subject}")
            ->line('A customer waits for an answer.')
            ->action('Open ticket', route('admin.tickets.show', $this->ticket));
    }
}
