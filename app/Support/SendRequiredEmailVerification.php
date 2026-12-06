<?php

namespace App\Support;

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;

/** Replaces the framework's listener: no verification email when nobody asks for it. */
class SendRequiredEmailVerification extends SendEmailVerificationNotification
{
    public function handle(Registered $event)
    {
        if (LoginSettings::requiresEmail()) {
            parent::handle($event);
        }
    }
}
