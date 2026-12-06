<?php

namespace App\Notifications;

use App\Models\Domain;
use App\Models\DomainOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DomainNeedsAttention extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Domain $domain, public readonly DomainOrder $item, public readonly string $problem)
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
        $years = $this->item->years.' '.($this->item->years === 1 ? 'year' : 'years');

        return (new MailMessage)->subject("{$this->item->action->label()} to do: {$this->domain->name}")
            ->line("{$this->domain->user->name} has paid for this: {$years}.")
            ->line($this->problem)
            ->action('Open domain', route('admin.domains.show', $this->domain));
    }
}
