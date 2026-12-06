<?php

namespace App\Services\Sms;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class PhoneVerification
{
    private const MINUTES = 10;

    private const MAX_TRIES = 5;

    public function __construct(private readonly SmsSender $sms) {}

    /** The number that a code was sent to and that still waits for it. */
    public function pendingPhone(User $user): ?string
    {
        return Cache::get($this->key($user))['phone'] ?? null;
    }

    /** @throws SmsException|ValidationException */
    public function send(User $user, string $phone, string $ip): void
    {
        // Every message costs money, so limit the account, the number and the address.
        $limits = [
            ["sms-minute:{$user->id}", 1, 60],
            ["sms-hour:{$user->id}", 5, 3600],
            ["sms-phone:{$phone}", 5, 86400],
            ["sms-ip:{$ip}", 15, 3600],
        ];
        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'phone' => __('Too many codes were sent. Try again in :minutes minute(s).', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]),
                ]);
            }
        }
        foreach ($limits as [$key, , $seconds]) {
            RateLimiter::hit($key, $seconds);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->sms->send($phone, __(':code is your :company verification code. It works for :minutes minutes.', [
            'code' => $code,
            'company' => Setting::read('company_name', (string) config('app.name')),
            'minutes' => self::MINUTES,
        ]));
        Cache::put($this->key($user), ['phone' => $phone, 'hash' => $this->hash($phone, $code)], now()->addMinutes(self::MINUTES));
        RateLimiter::clear($this->key($user).':tries');
    }

    public function verify(User $user, string $code): bool
    {
        $pending = Cache::get($this->key($user));
        if ($pending === null) {
            return false;
        }
        if (RateLimiter::hit($this->key($user).':tries', self::MINUTES * 60) > self::MAX_TRIES) {
            $this->cancel($user);

            return false;
        }
        if (! hash_equals($pending['hash'], $this->hash($pending['phone'], $code))) {
            return false;
        }

        $user->phone = $pending['phone'];
        $user->phone_verified_at = now();
        $user->save();
        $this->cancel($user);

        return true;
    }

    public function cancel(User $user): void
    {
        Cache::forget($this->key($user));
    }

    private function key(User $user): string
    {
        return "phone-code:{$user->id}";
    }

    private function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', "{$phone}|{$code}", (string) config('app.key'));
    }
}
