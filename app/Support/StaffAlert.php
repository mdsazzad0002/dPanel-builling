<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;

final class StaffAlert
{
    /** To the alert address from the settings, else to every administrator. */
    public static function send(Notification $notification): void
    {
        $address = Setting::read('alert_email');

        if ($address !== null) {
            Notifications::route('mail', $address)->notify($notification);

            return;
        }

        Notifications::send(User::query()->where('role', UserRole::Admin)->get(), $notification);
    }
}
