<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Sms\PhoneVerification;
use App\Services\Sms\SmsException;
use App\Support\LoginSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PhoneController extends Controller
{
    public function __construct(private readonly PhoneVerification $verification) {}

    public function edit(Request $request): Response
    {
        abort_if(LoginSettings::smsDriver() === null, 404);

        return Inertia::render('auth/VerifyPhone', [
            'phone' => $request->user()->phone,
            'pendingPhone' => $this->verification->pendingPhone($request->user()),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        abort_if(LoginSettings::smsDriver() === null, 404);

        if (is_string($request->input('phone'))) {
            $phone = (string) preg_replace('/[\s().-]+/', '', $request->input('phone'));
            $request->merge(['phone' => preg_replace('/^00/', '+', $phone)]);
        }
        $data = $request->validate(
            ['phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/D']],
            ['phone.regex' => __('Enter the number with its country code, such as +8801712345678.')],
        );

        try {
            $this->verification->send($request->user(), $data['phone'], (string) $request->ip());
        } catch (SmsException $e) {
            report($e);

            throw ValidationException::withMessages(['phone' => __('The code could not be sent. Please try again later.')]);
        }

        return to_route('phone.edit');
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'digits:6']]);

        if (! $this->verification->verify($request->user(), $data['code'])) {
            throw ValidationException::withMessages(['code' => __('The code is wrong or no longer works.')]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Phone number verified.')]);

        return redirect()->intended(route('dashboard'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->verification->cancel($request->user());

        return to_route('phone.edit');
    }
}
