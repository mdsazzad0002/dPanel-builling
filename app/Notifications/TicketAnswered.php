<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketAnswered extends Notification implements ShouldQueue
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

    public function toMail(object $notifiable): MailMessage
    {
        return EmailTemplates::mail('ticket_answered', [
            'name' => $this->ticket->user->name,
            'ticket_number' => (string) $this->ticket->id,
            'subject' => $this->ticket->subject,
        ], ['Open ticket', route('tickets.show', $this->ticket)]);
    }
}
