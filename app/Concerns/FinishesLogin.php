<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;

trait FinishesLogin
{
    /** For someone who proved who they are without a password; the second factor still counts. */
    protected function finishLoginOf(Request $request, User $user): RedirectResponse
    {
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);
            TwoFactorAuthenticationChallenged::dispatch($user);

            return to_route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();
        if (! $user->hasPassword()) {
            $request->session()->passwordConfirmed();
        }

        return redirect()->intended(route('dashboard'));
    }
}
