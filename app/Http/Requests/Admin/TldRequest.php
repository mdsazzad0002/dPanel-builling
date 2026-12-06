<?php

namespace App\Http\Requests\Admin;

use App\Enums\Currency;
use App\Enums\DomainStatus;
use App\Models\Domain;
use App\Models\Tld;
use App\Services\Domains\RegistrarManager;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TldRequest extends FormRequest
{
    private const NAME = '/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z][a-z0-9-]{0,61}[a-z0-9]$/D';

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'sort_order' => $this->input('sort_order') ?? 0,
            // An ending keeps its name: domains are tied to it.
            'name' => $this->tld()->name ?? (is_string($name) ? ltrim(strtolower(trim($name)), '.') : $name),
        ]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $money = ['nullable', 'string', 'regex:'.Money::PATTERN];

        return [
            'name' => ['bail', 'required', 'string', 'max:63', 'regex:'.self::NAME, Rule::unique('tlds', 'name')->ignore($this->tld()?->id)],
            'registrar' => ['required', 'string', Rule::in(array_keys(app(RegistrarManager::class)->all()))],
            'max_years' => ['required', 'integer', 'min:1', 'max:10'],
            'is_active' => ['boolean'],
            'sort_order' => ['integer', 'min:0', 'max:10000'],
            'prices' => ['nullable', 'array:'.implode(',', array_column(Currency::cases(), 'value'))],
            'prices.*' => ['array:register,renew,transfer'],
            'prices.*.register' => $money,
            'prices.*.renew' => $money,
            'prices.*.transfer' => $money,
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.regex' => __('Enter only the ending, like com or com.bd.'),
            'name.unique' => __('This ending is already in the list.'),
            'prices.*.*.regex' => __('Enter an amount like 1250 or 12.99.'),
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $registrar = app(RegistrarManager::class)->all()[$this->string('registrar')->value()];
            $name = $this->string('name')->value();
            if (! $registrar->canSell($name)) {
                $validator->errors()->add('registrar', __(':registrar cannot register .:name from here, because it needs extra facts about the owner. Choose "By hand".', ['registrar' => $registrar->name(), 'name' => $name]));
            }

            foreach ((array) $this->input('prices') as $currency => $price) {
                foreach (array_filter($price, filled(...)) as $action => $amount) {
                    if (Money::toMinor($amount) === 0) {
                        $validator->errors()->add("prices.{$currency}.{$action}", __('Enter more than 0, or leave it empty.'));
                    }
                }
                foreach (['register', 'renew'] as $action) {
                    if (array_filter($price, filled(...)) !== [] && blank($price[$action] ?? null)) {
                        $validator->errors()->add("prices.{$currency}.{$action}", __('Registering and renewing both need a price.'));
                    }
                }
            }
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $currencies = array_column($this->prices(), 'currency');
            if ($this->boolean('is_active') && $currencies === []) {
                $validator->errors()->add('prices', __('An ending that is for sale needs a price in at least one currency.'));
            }
            foreach ($this->renewedIn() as $currency) {
                if (! in_array($currency, $currencies, true)) {
                    $validator->errors()->add("prices.{$currency}.renew", __('Customers renew their domains in :currency, so it needs its prices.', ['currency' => $currency]));
                }
            }
        }];
    }

    /** @return list<array{currency: string, register: int, renew: int, transfer: int|null}> */
    public function prices(): array
    {
        $prices = [];
        foreach ((array) $this->input('prices') as $currency => $price) {
            if (filled($price['register'] ?? null)) {
                $prices[] = [
                    'currency' => (string) $currency,
                    'register' => Money::toMinor($price['register']),
                    'renew' => Money::toMinor($price['renew']),
                    'transfer' => filled($price['transfer'] ?? null) ? Money::toMinor($price['transfer']) : null,
                ];
            }
        }

        return $prices;
    }

    /** @return list<string> currencies with a price now that domains depend on */
    private function renewedIn(): array
    {
        $tld = $this->tld();

        return $tld === null ? [] : array_values($tld->prices
            ->filter(fn ($price) => Domain::query()->where('tld_id', $tld->id)->where('currency', $price->currency)->where('status', '!=', DomainStatus::Closed)->exists())
            ->map(fn ($price) => $price->currency->value)->all());
    }

    private function tld(): ?Tld
    {
        $tld = $this->route('tld');

        return $tld instanceof Tld ? $tld : null;
    }
}
