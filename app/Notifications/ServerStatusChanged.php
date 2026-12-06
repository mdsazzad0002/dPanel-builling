<?php

namespace App\Notifications;

use App\Enums\ServerStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServerStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $problems */
    public function __construct(
        public readonly string $serverName,
        public readonly ServerStatus $status,
        public readonly array $problems,
        public readonly string $url,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $state = match ($this->status) {
            ServerStatus::Down => 'is down',
            ServerStatus::Degraded => 'needs attention',
            default => 'is working again',
        };
        $mail = (new MailMessage)->subject("{$this->serverName} {$state}")->line("The server {$this->serverName} {$state}.");

        foreach ($this->problems as $problem) {
            $mail->line("- {$problem}");
        }

        return $mail->action('Open server', $this->url);
    }
}
