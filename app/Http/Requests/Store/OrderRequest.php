<?php

namespace App\Http\Requests\Store;

use App\Enums\BillingCycle;
use App\Models\ClientProfile;
use App\Models\Plan;
use App\Support\Countries;
use App\Support\Currencies;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'currency' => ['required', Rule::in(Currencies::activeCodes())],
            'cycle' => ['required', Rule::enum(BillingCycle::class)],
            'coupon' => ['nullable', 'string', 'max:40'],
            'total' => ['required', 'integer', 'min:0'],
            'company' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ()\-]{6,20}$/D'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:50'],
            'state' => ['nullable', 'string', 'max:50'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'country' => ['required', 'string', Rule::in(Countries::codes())],
            'tax_number' => ['nullable', 'string', 'max:50'],
            ...($this->plan()?->isVps() ? [
                'os' => ['required', 'string', Rule::in(array_keys($this->plan()->operatingSystems()))],
                // A label of a host name: letters, digits and dashes.
                'hostname' => ['nullable', 'string', 'max:63', 'regex:/^[a-zA-Z0-9]([a-zA-Z0-9-]*[a-zA-Z0-9])?$/D'],
            ] : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'os.required' => __('Choose an operating system.'),
            'os.in' => __('This operating system is not offered for this plan. Choose again.'),
            'hostname.regex' => __('Use only letters, digits and dashes, such as my-server.'),
        ];
    }

    /** @return array{os?: string, hostname?: string} what the order item keeps */
    public function options(): array
    {
        return array_filter([
            'os' => $this->safe()->string('os')->toString(),
            'hostname' => strtolower($this->safe()->string('hostname')->toString()),
        ], filled(...));
    }

    private function plan(): ?Plan
    {
        $plan = $this->route('plan');

        return $plan instanceof Plan ? $plan->loadMissing('servers') : null;
    }

    /** @return array<string, string|null> */
    public function details(): array
    {
        return $this->safe()->only(ClientProfile::FIELDS);
    }
}
