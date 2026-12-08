<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Tokens that log someone in once, for a short time. Only a hash of them is stored. */
final class LoginTokens
{
    /** A link in an email. */
    public const EMAIL = 'email';

    /** From the admin area into the account of a customer. */
    public const CUSTOMER = 'customer';

    public static function make(string $purpose, User $user, int $seconds, ?User $by = null): string
    {
        $token = Str::random(64);
        Cache::put(self::key($purpose, $token), ['user' => $user->id, 'state' => self::state($user), 'by' => $by?->id], $seconds);

        return $token;
    }

    public static function exists(string $purpose, string $token): bool
    {
        return Cache::has(self::key($purpose, $token));
    }

    /** @return array{user: User, by: int|null}|null null when it is used, too old, or the email or password changed since */
    public static function use(string $purpose, string $token): ?array
    {
        $data = Cache::pull(self::key($purpose, $token));
        $user = is_array($data) ? User::query()->whereKey($data['user'])->first() : null;

        return $user !== null && hash_equals($data['state'], self::state($user)) ? ['user' => $user, 'by' => $data['by']] : null;
    }

    private static function key(string $purpose, string $token): string
    {
        return "login-token:{$purpose}:".hash('sha256', $token);
    }

    private static function state(User $user): string
    {
        return hash('sha256', $user->email.'|'.$user->password.'|'.$user->role->value);
    }
}
