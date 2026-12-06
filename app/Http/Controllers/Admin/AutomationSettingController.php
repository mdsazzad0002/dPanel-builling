<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Setting;
use App\Support\Automation;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AutomationSettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('admin/Automation', [
            'settings' => [
                'renew_days' => Automation::renewDays(),
                'reminder_days' => implode(', ', Automation::reminderDays()),
                'auto_suspend' => Automation::suspendDays() !== null,
                'suspend_days' => (int) Setting::read('suspend_days', (string) Automation::DEFAULTS['suspend_days']),
                'terminate_days' => Automation::terminateDays(),
                'domain_renew_days' => Automation::domainRenewDays(),
            ],
            'ran_at' => Setting::read('automation_ran_at'),
            'to_terminate' => Service::query()->tap(Service::toTerminate(...))->count(),
            'command' => 'cd '.base_path().' && php8.4 artisan schedule:run',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'renew_days' => ['required', 'integer', 'min:1', 'max:60'],
            'reminder_days' => ['nullable', 'string', 'max:50', function (string $attribute, mixed $value, Closure $fail): void {
                $parts = array_filter(array_map(trim(...), explode(',', (string) $value)), fn (string $part) => $part !== '');
                if (count($parts) !== count(Automation::days((string) $value)) || count($parts) > 5) {
                    $fail(__('Write up to 5 different numbers of days from 1 to 60, like 7, 1.'));
                }
            }],
            'auto_suspend' => ['required', 'boolean'],
            'suspend_days' => ['required', 'integer', 'min:0', 'max:60'],
            'terminate_days' => ['required', 'integer', 'min:1', 'max:365', 'gt:suspend_days'],
            'domain_renew_days' => ['required', 'integer', 'min:1', 'max:90'],
        ], [
            'terminate_days.gt' => __('This must be later than the suspension.'),
        ]);

        Setting::write([
            ...array_map(fn (mixed $value) => (string) $value, $data),
            'reminder_days' => implode(',', Automation::days((string) ($data['reminder_days'] ?? ''))) ?: 'none',
            'auto_suspend' => $request->boolean('auto_suspend') ? '1' : '0',
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return to_route('admin.automation.edit');
    }
}
