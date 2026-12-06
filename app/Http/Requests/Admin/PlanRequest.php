<?php

namespace App\Http\Requests\Admin;

use App\Enums\BillingCycle;
use App\Enums\Currency;
use App\Enums\PlanCategory;
use App\Models\Server;
use App\Models\ServerPackage;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PlanRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $features = $this->input('features');
        $this->merge([
            'is_public' => $this->boolean('is_public'),
            'is_featured' => $this->boolean('is_featured'),
            'category' => $this->input('category') ?: PlanCategory::Shared->value,
            'sort_order' => $this->input('sort_order') ?? 0,
            // One feature a line in the form.
            'features' => is_string($features)
                ? array_values(array_filter(array_map(trim(...), preg_split('/\R/', $features) ?: []), filled(...)))
                : $features,
        ]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $currencies = array_column(Currency::cases(), 'value');
        $cycles = array_column(BillingCycle::cases(), 'value');
        $money = ['nullable', 'string', 'regex:'.Money::PATTERN];

        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'package_slug' => ['required', 'string', Rule::exists('server_packages', 'slug')],
            'features' => ['nullable', 'array', 'max:20'],
            'features.*' => ['string', 'max:150'],
            'category' => ['required', Rule::enum(PlanCategory::class)],
            'is_public' => ['boolean'],
            'is_featured' => ['boolean'],
            'sort_order' => ['integer', 'min:0', 'max:10000'],
            'server_ids' => ['nullable', 'array'],
            'server_ids.*' => ['integer', 'distinct', Rule::exists('servers', 'id')],
            'prices' => ['nullable', 'array:'.implode(',', $currencies)],
            'prices.*' => ['array:'.implode(',', $cycles)],
            'prices.*.*' => ['array:amount,setup_fee'],
            'prices.*.*.amount' => $money,
            'prices.*.*.setup_fee' => $money,
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $with = ServerPackage::query()->where('slug', $this->input('package_slug'))->pluck('server_id')->all();
            if (array_diff($this->serverIds(), $with) !== []) {
                $validator->errors()->add('server_ids', __('A chosen server does not have this package.'));
            }
            // A plan is hosting or a VPS: one way to provision it.
            if (Server::query()->whereKey($this->serverIds())->distinct()->count('type') > 1) {
                $validator->errors()->add('server_ids', __('Choose only dPanel servers or only Proxmox servers for one plan.'));
            }

            foreach ((array) $this->input('prices') as $currency => $cycles) {
                foreach ($cycles as $cycle => $price) {
                    $amount = $price['amount'] ?? null;
                    if (filled($amount) && Money::toMinor($amount) === 0) {
                        $validator->errors()->add("prices.{$currency}.{$cycle}.amount", __('Leave the price empty if this cycle is not sold.'));
                    } elseif (blank($amount) && filled($price['setup_fee'] ?? null)) {
                        $validator->errors()->add("prices.{$currency}.{$cycle}.amount", __('A setup fee needs a price.'));
                    }
                }
            }

            if ($this->boolean('is_public') && ($this->serverIds() === [] || $this->prices() === [])) {
                $validator->errors()->add('is_public', __('A plan in the store needs a server and a price.'));
            }
        }];
    }

    /** @return list<int> */
    public function serverIds(): array
    {
        return array_values(array_map(intval(...), (array) $this->input('server_ids')));
    }

    /** @return list<array{currency: string, cycle: string, amount: int, setup_fee: int}> */
    public function prices(): array
    {
        $prices = [];
        foreach ((array) $this->input('prices') as $currency => $cycles) {
            foreach ($cycles as $cycle => $price) {
                if (filled($price['amount'] ?? null)) {
                    $prices[] = [
                        'currency' => (string) $currency,
                        'cycle' => (string) $cycle,
                        'amount' => Money::toMinor($price['amount']),
                        'setup_fee' => Money::toMinor(($price['setup_fee'] ?? null) ?: '0'),
                    ];
                }
            }
        }

        return $prices;
    }
}
