<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Billing\InvoiceMaker;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\OnlineGateway;
use App\Services\Payments\PaymentGateway;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BillingSettingController extends Controller
{
    public function edit(GatewayManager $gateways): Response
    {
        return Inertia::render('admin/Billing', [
            'settings' => [
                'company_address' => Setting::read('company_address'),
                'company_tax_number' => Setting::read('company_tax_number'),
                'invoice_prefix' => Setting::read('invoice_prefix', 'INV-'),
                'invoice_due_days' => Setting::read('invoice_due_days', (string) InvoiceMaker::DUE_DAYS),
                'tax_name' => Setting::read('tax_name'),
                'tax_rate' => Setting::read('tax_rate', '0'),
            ],
            'gateways' => array_values(array_map(function (PaymentGateway $gateway) use ($gateways): array {
                $setting = $gateways->setting($gateway->key());

                return [
                    'key' => $gateway->key(),
                    'name' => $gateway->name(),
                    'is_online' => $gateway instanceof OnlineGateway,
                    'is_enabled' => $setting->is_enabled,
                    'is_sandbox' => $setting->is_sandbox,
                    'currencies' => $setting->currencies ?? array_column($gateway->currencies(), 'value'),
                    'all_currencies' => array_column($gateway->currencies(), 'value'),
                    'webhook_url' => $gateway instanceof OnlineGateway ? route('payments.webhook', $gateway->key()) : null,
                    'fields' => array_map(fn (array $field) => [
                        ...$field,
                        'value' => $field['type'] === 'secret' ? '' : $setting->value($field['name']),
                        'is_set' => $setting->value($field['name']) !== '',
                    ], $gateway->fields()),
                ];
            }, $gateways->all())),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Setting::write($request->validate([
            'company_address' => ['nullable', 'string', 'max:500'],
            'company_tax_number' => ['nullable', 'string', 'max:50'],
            'invoice_prefix' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\/_-]+$/D'],
            'invoice_due_days' => ['required', 'integer', 'min:1', 'max:90'],
            'tax_name' => ['nullable', 'string', 'max:30'],
            'tax_rate' => ['bail', 'required', 'string', 'regex:'.Money::PATTERN, function (string $attribute, string $value, Closure $fail): void {
                if (Money::toMinor($value) > 10000) {
                    $fail(__('The tax cannot be more than 100%.'));
                }
            }],
        ]));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return to_route('admin.billing.edit');
    }

    public function gateway(Request $request, string $gateway, GatewayManager $gateways): RedirectResponse
    {
        $method = $gateways->all()[$gateway] ?? abort(404);
        $setting = $gateways->setting($gateway);
        $isEnabled = $request->boolean('is_enabled');

        $rules = [
            'currencies' => [Rule::requiredIf($isEnabled), 'array'],
            'currencies.*' => ['string', Rule::in(array_column($method->currencies(), 'value'))],
        ];
        foreach ($method->fields() as $field) {
            $isKept = $field['type'] === 'secret' && $setting->value($field['name']) !== '';
            $rules['config.'.$field['name']] = [Rule::requiredIf($isEnabled && ! $isKept), 'nullable', 'string', 'max:2000'];
        }
        $data = $request->validate($rules, attributes: array_column(
            array_map(fn (array $field) => ['config.'.$field['name'], $field['label']], $method->fields()), 1, 0,
        ));

        $config = [];
        foreach ($method->fields() as $field) {
            $value = $data['config'][$field['name']] ?? null;
            // An empty secret keeps the old one: the browser never had it.
            $config[$field['name']] = $field['type'] === 'secret' && blank($value) ? $setting->value($field['name']) : $value;
        }

        $setting->fill([
            'is_enabled' => $isEnabled,
            'is_sandbox' => $request->boolean('is_sandbox'),
            'currencies' => array_values($data['currencies'] ?? []),
            'config' => $config,
        ])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name saved.', ['name' => $method->name()])]);

        return to_route('admin.billing.edit');
    }
}
