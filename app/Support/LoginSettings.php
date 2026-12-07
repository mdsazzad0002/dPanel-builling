<?php

namespace App\Support;

use App\Enums\SocialProvider;
use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** What an administrator chose for logging in and verification. Everything is off until they turn it on. */
final class LoginSettings
{
    public static function requiresEmail(): bool
    {
        return Setting::read('require_email_verification') === '1';
    }

    public static function requiresPhone(): bool
    {
        // Without a way to send the code, nobody could get in.
        return Setting::read('require_phone_verification') === '1' && self::smsDriver() !== null;
    }

    /** Customers may log in with a link in an email. */
    public static function allowsLink(): bool
    {
        return Setting::read('login_link_enabled') === '1';
    }

    /** @return 'twilio'|'http'|'log'|null */
    public static function smsDriver(): ?string
    {
        return match (Setting::read('sms_driver')) {
            'twilio' => 'twilio',
            'http' => 'http',
            // Writes the codes to the log, so never outside development.
            'log' => app()->environment('local', 'testing') ? 'log' : null,
            default => null,
        };
    }

    public static function isEnabled(SocialProvider $provider): bool
    {
        return Setting::read("{$provider->value}_enabled") === '1'
            && Setting::read("{$provider->value}_client_id") !== null
            && self::secret("{$provider->value}_client_secret") !== null;
    }

    /** @return list<array{key: string, label: string}> */
    public static function enabledProviders(): array
    {
        return array_map(
            fn (SocialProvider $provider): array => ['key' => $provider->value, 'label' => $provider->label()],
            array_values(array_filter(SocialProvider::cases(), self::isEnabled(...))),
        );
    }

    public static function secret(string $key): ?string
    {
        $value = Setting::read($key);
        if ($value === null) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException $e) {
            // APP_KEY changed: the administrator has to enter it again.
            report($e);

            return null;
        }
    }
}
