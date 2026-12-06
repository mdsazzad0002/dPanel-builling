<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Support\LoginSettings;
use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;

/** The `verified` middleware: asks only for what the administrator requires. */
class EnsureUserIsVerified extends EnsureEmailIsVerified
{
    public function handle($request, Closure $next, $redirectToRoute = null)
    {
        $user = $request->user();

        // Administrators are made on the server. A broken mail or SMS setup must not lock them out of fixing it.
        if ($user?->role === UserRole::Admin) {
            return $next($request);
        }
        if ($user === null || (LoginSettings::requiresEmail() && ! $user->hasVerifiedEmail())) {
            return parent::handle($request, $next, $redirectToRoute);
        }
        if (LoginSettings::requiresPhone() && $user->phone_verified_at === null) {
            return $request->expectsJson()
                ? abort(403, 'Your phone number is not verified.')
                : redirect()->guest(route('phone.edit'));
        }

        return $next($request);
    }
}
