<?php

namespace App\Notifications;

use App\Http\Controllers\Auth\LoginLinkController;
use App\Models\User;
use App\Support\EmailTemplates;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Not queued: the link must not lie around in the jobs table, and the person waits for it. */
class LoginLink extends Notification
{
    public function __construct(public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return EmailTemplates::mail('login_link', ['name' => $notifiable->name, 'minutes' => (string) LoginLinkController::MINUTES], ['Log in', $this->url]);
    }
}
