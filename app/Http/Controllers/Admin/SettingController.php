<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class SettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('admin/Settings', [
            'settings' => [
                'company_name' => Setting::read('company_name', (string) config('app.name')),
                'tagline' => Setting::read('tagline'),
                'alert_email' => Setting::read('alert_email'),
                'support_email' => Setting::read('support_email'),
                'support_phone' => Setting::read('support_phone'),
                'default_currency' => Setting::read('default_currency', Currency::BDT->value),
                'primary_color' => Setting::read('primary_color'),
            ],
            'currencies' => array_column(Currency::cases(), 'value'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:100'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'alert_email' => ['nullable', 'email', 'max:255'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
            'default_currency' => ['required', Rule::enum(Currency::class)],
            'primary_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // No SVG: it can carry scripts.
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000'],
            'remove_logo' => ['boolean'],
        ]);
        unset($data['logo'], $data['remove_logo']);

        $oldLogo = Setting::read('logo_path');
        $replaced = $request->hasFile('logo') || $request->boolean('remove_logo');
        if ($replaced) {
            $data['logo_path'] = $request->file('logo')?->store('branding', 'public');
            if ($data['logo_path'] === false) {
                throw new RuntimeException('The logo could not be stored.');
            }
        }
        Setting::write($data);
        if ($replaced && $oldLogo !== null) {
            Storage::disk('public')->delete($oldLogo);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return to_route('admin.settings.edit');
    }
}
