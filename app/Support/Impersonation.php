<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** An administrator who looks at the shop as one of the customers. */
final class Impersonation
{
    private const KEY = 'impersonator';

    /** The ID of the administrator, when this is not really the customer. */
    public static function by(Request $request): ?int
    {
        $id = $request->hasSession() ? $request->session()->get(self::KEY) : null;

        return is_int($id) ? $id : null;
    }

    public static function start(Request $request, User $admin, User $customer): void
    {
        self::switchTo($request, $customer);
        $request->session()->put(self::KEY, $admin->id);
        ActivityLog::record($customer, 'login.as', impersonator: $admin->id);
    }

    /** False when that person is no longer an administrator; then nobody is logged in. */
    public static function stop(Request $request): bool
    {
        $admin = User::query()->where('role', UserRole::Admin)->find(self::by($request));
        if ($admin === null) {
            Auth::logout();
            $request->session()->invalidate();

            return false;
        }
        self::switchTo($request, $admin);

        return true;
    }

    /** Nothing of the old session stays, such as a password that was just confirmed. */
    private static function switchTo(Request $request, User $user): void
    {
        $request->session()->invalidate();
        $request->attributes->set(self::KEY, true);
        Auth::login($user);
        $request->session()->regenerateToken();
    }

    /** Switching is not a login of that person. */
    public static function isSwitching(Request $request): bool
    {
        return $request->attributes->has(self::KEY);
    }
}
