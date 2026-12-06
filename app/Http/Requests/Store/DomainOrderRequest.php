<?php

namespace App\Http\Requests\Store;

use App\Enums\DomainAction;
use App\Services\Domains\Nameservers;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** The billing details are also the owner of the domain, and registrars want more of them. */
class DomainOrderRequest extends OrderRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['nameservers' => $this->boolean('own_nameservers') ? Nameservers::clean((array) $this->input('nameservers')) : Nameservers::default()]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            ...Arr::except(parent::rules(), ['cycle', 'coupon']),
            'name' => ['required', 'string', 'max:253'],
            'action' => ['required', Rule::enum(DomainAction::class)->except(DomainAction::Renew)],
            'years' => ['required', 'integer', 'min:1', 'max:10'],
            'auth_code' => ['exclude_unless:action,transfer', 'required', 'string', 'max:255'],
            'nameservers' => ['required', 'array', $this->checkNameservers(...)],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ()\-]{6,20}$/D', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && PhoneNumber::parse($value) === null) {
                    $fail(__('Start the phone number with + and the country code.'));
                }
            }],
            'postcode' => ['required', 'string', 'max:20'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['nameservers.required' => __('Give 2 to 6 different nameservers, like ns1.example.com.')];
    }

    /** @param list<string> $value cleaned */
    private function checkNameservers(string $attribute, array $value, Closure $fail): void
    {
        $name = $this->input('name');
        if (! Nameservers::areValid($value)) {
            $fail($this->messages()['nameservers.required']);
        } elseif ($this->input('action') === 'register' && is_string($name) && str_contains(implode(' ', $value).' ', '.'.strtolower($name).' ')) {
            // The registry knows no address of a server in a domain that does not exist yet.
            $fail(__('A new domain cannot start with nameservers of its own.'));
        }
    }
}
