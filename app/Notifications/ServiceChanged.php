<?php

namespace App\Notifications;

use App\Enums\ServiceStatus;
use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServiceChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Service $service)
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
        $name = $this->service->plan_name;
        $mail = match ($this->service->status) {
            ServiceStatus::Suspended => (new MailMessage)->subject("Your hosting {$name} is suspended")
                ->line('Your websites and mailboxes do not work until it is restored. Your data is kept.'),
            ServiceStatus::Terminated => (new MailMessage)->subject("Your hosting {$name} is closed")
                ->line($this->service->delete_after === null
                    ? 'Your websites and mailboxes no longer work.'
                    : "Your data will be deleted after {$this->service->delete_after->toFormattedDateString()}. Contact us before that day if you want it back."),
            default => (new MailMessage)->subject("Your hosting {$name} is ready")
                ->line('You can open the control panel from your account, without another password.'),
        };
        if ($this->service->status === ServiceStatus::Suspended && $this->service->suspend_reason !== null) {
            $mail->line("Reason: {$this->service->suspend_reason}");
        }

        return $mail->action('Open hosting', route('services.show', $this->service));
    }
}
