<?php

namespace App\Http\Controllers\Auth;

use App\Concerns\FinishesLogin;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\LoginLink;
use App\Support\LoginSettings;
use App\Support\LoginTokens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Logging in with a link in an email instead of a password. For customers only. */
class LoginLinkController extends Controller
{
    use FinishesLogin;

    public const MINUTES = 15;

    public function create(Request $request): Response
    {
        $this->mustBeOn();

        return Inertia::render('auth/LoginLink', ['status' => $request->session()->get('status')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->mustBeOn();
        $email = Str::lower($request->validate(['email' => ['required', 'string', 'email', 'max:255']])['email']);

        // After the answer, so nobody can see from the time whether there is such an account.
        defer(fn () => RateLimiter::attempt('login-link:'.$email, 3, function () use ($email): void {
            $user = User::query()->where('email', $email)->where('role', UserRole::Client)->first();
            $user?->notify(new LoginLink(route('login.link.show', LoginTokens::make(LoginTokens::EMAIL, $user, self::MINUTES * 60))));
        }, 600));

        return to_route('login.link.create')->with('status', __('If there is an account with this email, the link is on its way. It works once, for :minutes minutes.', ['minutes' => self::MINUTES]));
    }

    /** Only a page with a button: mail programs open links to check them, and would use it up. */
    public function show(string $token): Response|RedirectResponse
    {
        $this->mustBeOn();

        return LoginTokens::exists(LoginTokens::EMAIL, $token)
            ? Inertia::render('auth/LoginLinkUse', ['token' => $token])
            : $this->tooLate();
    }

    public function use(Request $request, string $token): RedirectResponse
    {
        $this->mustBeOn();
        $user = LoginTokens::use(LoginTokens::EMAIL, $token)['user'] ?? null;

        return $user === null || $user->isStaff() ? $this->tooLate() : $this->finishLoginOf($request, $user);
    }

    private function tooLate(): RedirectResponse
    {
        return to_route('login.link.create')->withErrors(['email' => __('This link no longer works. Ask for a new one.')]);
    }

    private function mustBeOn(): void
    {
        abort_unless(LoginSettings::allowsLink(), 404);
    }
}
