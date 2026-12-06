<?php

namespace App\Support;

use App\Models\Setting;

/** When the automation does what, in days. The staff change them under Automation. */
final class Automation
{
    public const DEFAULTS = [
        'renew_days' => 14,
        'reminder_days' => '7,1',
        'suspend_days' => 3,
        'terminate_days' => 30,
        'domain_renew_days' => 30,
    ];

    /** A hosting renewal invoice is made this many days before the due date. */
    public static function renewDays(): int
    {
        return self::number('renew_days');
    }

    /** @return list<int> days before the due date, largest first */
    public static function reminderDays(): array
    {
        return self::days((string) Setting::read('reminder_days', self::DEFAULTS['reminder_days']));
    }

    /** Days after the due date; null when hosting is never suspended by itself. */
    public static function suspendDays(): ?int
    {
        return Setting::read('auto_suspend', '1') === '1' ? self::number('suspend_days') : null;
    }

    /** Days after the due date when a suspended account is shown to the staff to terminate. */
    public static function terminateDays(): int
    {
        return self::number('terminate_days');
    }

    /** A domain with automatic renewal gets its invoice this many days before it ends. */
    public static function domainRenewDays(): int
    {
        return self::number('domain_renew_days');
    }

    /** @return list<int> */
    public static function days(string $text): array
    {
        $days = array_unique(array_map(intval(...), array_filter(array_map(trim(...), explode(',', $text)), is_numeric(...))));
        $days = array_values(array_filter($days, fn (int $day) => $day >= 1 && $day <= 60));
        rsort($days);

        return $days;
    }

    /** @param key-of<self::DEFAULTS> $key */
    private static function number(string $key): int
    {
        return (int) Setting::read($key, (string) self::DEFAULTS[$key]);
    }
}
