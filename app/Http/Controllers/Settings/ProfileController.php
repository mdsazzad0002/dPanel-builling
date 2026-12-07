<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\BillingDetailsRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\ClientProfile;
use App\Support\Countries;
use App\Support\LoginSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => LoginSettings::requiresEmail(),
            'canVerifyPhone' => LoginSettings::smsDriver() !== null,
            'profile' => $request->user()->profile?->only(ClientProfile::FIELDS),
            'countries' => Countries::codes(),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /** For the next invoices; one that exists keeps the details it was made with. */
    public function updateBilling(BillingDetailsRequest $request): RedirectResponse
    {
        $request->user()->profile()->updateOrCreate([], $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Billing details updated.')]);

        return to_route('profile.edit');
    }
}
