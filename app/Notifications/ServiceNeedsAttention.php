<?php

namespace App\Notifications;

use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServiceNeedsAttention extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Service $service, public readonly string $problem)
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
        return (new MailMessage)->subject("Hosting to check: {$this->service->plan_name} of {$this->service->user->name}")
            ->line('The customer has paid, but this could not be done on the server.')
            ->line($this->problem)
            ->action('Open service', route('admin.services.show', $this->service));
    }
}
