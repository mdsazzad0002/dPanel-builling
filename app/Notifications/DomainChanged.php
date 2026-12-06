<?php

namespace App\Notifications;

use App\Models\Domain;
use App\Support\EmailTemplates;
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
        $key = 'domain_'.$this->action;

        return EmailTemplates::mail(array_key_exists($key, EmailTemplates::all()) ? $key : 'domain_active', [
            'name' => $this->domain->user->name,
            'domain' => $this->domain->name,
            'end_date' => $this->domain->expires_at?->toFormattedDateString(),
            'nameservers' => implode(', ', $this->domain->nameservers ?? []),
        ], ['Open domain', route('domains.show', $this->domain)]);
    }
}
