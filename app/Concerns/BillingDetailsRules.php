<?php

namespace App\Concerns;

use App\Support\Countries;
use Illuminate\Validation\Rule;

/** The same for an order and for the profile page. */
trait BillingDetailsRules
{
    /** @return array<string, array<mixed>> for ClientProfile::FIELDS */
    protected function billingRules(): array
    {
        return [
            'company' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ()\-]{6,20}$/D'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:50'],
            'state' => ['nullable', 'string', 'max:50'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'country' => ['required', 'string', Rule::in(Countries::codes())],
            'tax_number' => ['nullable', 'string', 'max:50'],
        ];
    }
}
