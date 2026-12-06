<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** `staff` lets admins and staff in, `staff:admin` only admins. */
class EnsureUserIsStaff
{
    public function handle(Request $request, Closure $next, ?string $level = null): Response
    {
        $user = $request->user();
        $allowed = $level === 'admin' ? [UserRole::Admin] : [UserRole::Admin, UserRole::Staff];
        abort_unless($user !== null && in_array($user->role, $allowed, true), 403);

        if (config('billing.require_staff_2fa') && $user->two_factor_confirmed_at === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Turn on two-factor authentication to open the admin area.')]);

            return to_route('security.edit');
        }

        return $next($request);
    }
}
