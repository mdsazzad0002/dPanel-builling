<?php

namespace App\Notifications;

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\User;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServiceChanged extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'restored'|'upgraded'|'moved'|'given'|'received'|null $event null: what its status says */
    public function __construct(public readonly Service $service, public readonly ?string $event = null)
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
        $key = 'service_'.($this->event ?? match ($this->service->status) {
            ServiceStatus::Suspended => 'suspended',
            ServiceStatus::Terminated => 'terminated',
            default => 'ready',
        });

        return EmailTemplates::mail($key, [
            'name' => $notifiable instanceof User ? $notifiable->name : $this->service->user->name,
            'plan' => $this->service->plan_name,
            'reason' => $this->service->suspend_reason,
            'server' => (string) parse_url((string) $this->service->server?->url, PHP_URL_HOST),
            'delete_date' => $this->service->delete_after?->toFormattedDateString(),
        ], $this->event === 'given' ? ['Open your hosting', route('services.index')] : ['Open hosting', route('services.show', $this->service)]);
    }
}
