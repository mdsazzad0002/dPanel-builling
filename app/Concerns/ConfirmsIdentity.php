<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

/** For requests that need the current password, also from people who only log in with Google or Facebook. */
trait ConfirmsIdentity
{
    use PasswordValidationRules;

    /** @return array<string, array<mixed>> */
    protected function identityRules(Request $request, string $field): array
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->hasPassword()) {
            return [$field => $this->currentPasswordRules()];
        }

        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);
        if (Date::now()->unix() - $confirmedAt > (int) config('auth.password_timeout', 10800)) {
            throw ValidationException::withMessages([$field => __('Log out, log in again and then retry.')]);
        }

        return [];
    }
}
