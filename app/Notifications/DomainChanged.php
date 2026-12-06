<?php

namespace App\Notifications;

use App\Models\Domain;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DomainChanged extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param string $action as in the events of the domain */
    public function __construct(public readonly Domain $domain, public readonly string $action)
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
        $name = $this->domain->name;
        $until = $this->domain->expires_at?->toFormattedDateString();
        $warning = 'If this was not you, change your password and contact us now.';
        $mail = match ($this->action) {
            'transfer_started' => (new MailMessage)->subject("The transfer of {$name} has started")
                ->line('This can take up to a week. You may get an email from your old registrar; approve the transfer there.'),
            'renewed' => (new MailMessage)->subject("{$name} is renewed")->line("It is yours until {$until}."),
            'expired' => (new MailMessage)->subject("{$name} has expired")
                ->line('Your website and email on it may stop working. Renew it soon, or you can lose it.'),
            'nameservers_changed' => (new MailMessage)->subject("The nameservers of {$name} have changed")
                ->line('New nameservers: '.implode(', ', $this->domain->nameservers ?? []))->line($warning),
            'unlocked' => (new MailMessage)->subject("{$name} is unlocked")
                ->line('It can now be moved to another registrar.')->line($warning),
            'code_shown' => (new MailMessage)->subject("The transfer code of {$name} was opened")
                ->line('With this code the domain can be moved to another registrar.')->line($warning),
            default => (new MailMessage)->subject("{$name} is yours")->line("It is active until {$until}."),
        };

        return $mail->action('Open domain', route('domains.show', $this->domain));
    }
}
