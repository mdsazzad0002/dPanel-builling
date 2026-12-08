<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SocialProvider;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\LoginSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LoginSettingController extends Controller
{
    private const SWITCHES = ['require_email_verification', 'require_phone_verification', 'login_link_enabled', 'google_enabled', 'facebook_enabled'];

    private const TEXTS = ['google_client_id', 'facebook_client_id', 'sms_driver', 'twilio_sid', 'twilio_from', 'sms_http_url', 'sms_http_method', 'sms_http_success'];

    /** Encrypted, never sent to the browser, and kept when left empty. */
    private const SECRETS = ['google_client_secret', 'facebook_client_secret', 'twilio_token', 'sms_http_params'];

    public function edit(): Response
    {
        return Inertia::render('admin/LoginSettings', [
            'switches' => collect(self::SWITCHES)->mapWithKeys(fn (string $key): array => [$key => Setting::read($key) === '1']),
            'texts' => collect(self::TEXTS)->mapWithKeys(fn (string $key): array => [$key => Setting::read($key, '')]),
            'saved' => collect(self::SECRETS)->mapWithKeys(fn (string $key): array => [$key => LoginSettings::secret($key) !== null]),
            'callbacks' => collect(SocialProvider::cases())->mapWithKeys(fn (SocialProvider $provider): array => [$provider->value => route('social.callback', $provider)]),
            'mailIsReal' => ! in_array(config('mail.default'), ['log', 'array'], true),
            'canLogSms' => app()->environment('local', 'testing'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $secret = fn (string $key, string $field, string $value): array => [
            Rule::requiredIf(fn (): bool => (string) $request->input($field) === $value && LoginSettings::secret($key) === null),
            'nullable', 'string', 'max:2000',
        ];
        $drivers = app()->environment('local', 'testing') ? ['twilio', 'http', 'log'] : ['twilio', 'http'];

        $data = $request->validate([
            'require_email_verification' => ['required', 'boolean'],
            'require_phone_verification' => ['required', 'boolean'],
            'login_link_enabled' => ['sometimes', 'boolean'],
            'google_enabled' => ['required', 'boolean'],
            'facebook_enabled' => ['required', 'boolean'],
            'google_client_id' => ['nullable', 'required_if_accepted:google_enabled', 'string', 'max:255'],
            'google_client_secret' => $secret('google_client_secret', 'google_enabled', '1'),
            'facebook_client_id' => ['nullable', 'required_if_accepted:facebook_enabled', 'string', 'max:255'],
            'facebook_client_secret' => $secret('facebook_client_secret', 'facebook_enabled', '1'),
            'sms_driver' => ['nullable', 'required_if_accepted:require_phone_verification', Rule::in($drivers)],
            'twilio_sid' => ['nullable', 'required_if:sms_driver,twilio', 'string', 'max:100'],
            'twilio_token' => $secret('twilio_token', 'sms_driver', 'twilio'),
            'twilio_from' => ['nullable', 'required_if:sms_driver,twilio', 'string', 'max:30'],
            'sms_http_url' => ['nullable', 'required_if:sms_driver,http', 'url:https', 'max:500'],
            'sms_http_method' => ['nullable', 'required_if:sms_driver,http', Rule::in(['GET', 'POST'])],
            'sms_http_params' => [...$secret('sms_http_params', 'sms_driver', 'http'), 'regex:/\{(phone|digits)\}/', 'regex:/\{message\}/'],
            'sms_http_success' => ['nullable', 'string', 'max:100'],
        ], [
            'required' => __('Fill this in.'),
            'required_if' => __('Fill this in.'),
            'required_if_accepted' => __('Fill this in.'),
            'sms_driver.required_if_accepted' => __('Phone verification needs an SMS gateway.'),
            'sms_http_params.regex' => __('Use {phone} or {digits}, and {message}.'),
        ]);

        $values = [];
        foreach (self::SWITCHES as $key) {
            $values[$key] = $request->boolean($key) ? '1' : '0';
        }
        foreach (self::TEXTS as $key) {
            $values[$key] = $data[$key] ?? null;
        }
        foreach (self::SECRETS as $key) {
            if (filled($data[$key] ?? null)) {
                $values[$key] = Crypt::encryptString($data[$key]);
            }
        }
        Setting::write($values);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return to_route('admin.login-settings.edit');
    }
}
