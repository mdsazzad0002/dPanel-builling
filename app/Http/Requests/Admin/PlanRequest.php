<?php

namespace App\Http\Requests\Admin;

use App\Enums\BillingCycle;
use App\Enums\PlanCategory;
use App\Enums\ServerType;
use App\Models\Plan;
use App\Models\Server;
use App\Models\ServerPackage;
use App\Support\Currencies;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PlanRequest extends FormRequest
{
    /** What dPanel takes: the lowest and the highest. 0 is no limit, but none for websites and databases. */
    public const LIMITS = [
        'storage_mb' => [1, 1048576],
        'websites' => [0, 99999],
        'databases' => [0, 99999],
        'mailboxes' => [1, 99999],
        'bandwidth_gb' => [0, 1048576],
        'cpu_percent' => [0, 6400],
        'memory_mb' => [0, 1048576],
        'processes' => [0, 100000],
        'emails_per_hour' => [0, 1000000],
        'emails_per_day' => [0, 10000000],
    ];

    /** What dPanel lets a plan give, and what a new plan starts with. */
    public const PERMISSIONS = [
        'manage_websites', 'use_file_manager', 'manage_ssl', 'manage_cron_jobs', 'manage_redis', 'manage_git', 'use_terminal',
        'manage_dns', 'manage_email', 'manage_databases', 'manage_backups', 'manage_mail_dns', 'view_mail_health',
    ];

    /** Only for a reseller account. */
    public const RESELLER_PERMISSIONS = ['manage_users', 'manage_php', 'manage_migrations', 'view_monitoring'];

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
        $currency = Currencies::main();
        $cycles = array_column(BillingCycle::cases(), 'value');
        $money = ['nullable', 'string', 'regex:'.$currency->pattern()];

        $unused = Rule::excludeIf(filled($this->input('package_slug')));

        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'package_slug' => ['nullable', 'string', Rule::exists('server_packages', 'slug'), Rule::notIn($this->ownPackages())],
            // Without a package the plan has its own limits.
            'limits' => [$unused, 'required', 'array'],
            ...array_combine(
                array_map(fn (string $name) => "limits.{$name}", array_keys(self::LIMITS)),
                array_map(fn (array $range) => [$unused, 'required', 'integer', 'between:'.implode(',', $range)], array_values(self::LIMITS)),
            ),
            'limits.enforce_storage' => [$unused, 'boolean'],
            'limits.block_bandwidth' => [$unused, 'boolean'],
            'access' => [$unused, 'nullable', 'array:role,permissions'],
            'access.role' => [$unused, 'required_with:access', Rule::in(['general', 'reseller'])],
            'access.permissions' => [$unused, 'nullable', 'array'],
            'access.permissions.*' => [$unused, 'string', 'distinct', Rule::in([
                ...self::PERMISSIONS, ...($this->input('access.role') === 'reseller' ? self::RESELLER_PERMISSIONS : []),
            ])],
            'features' => ['nullable', 'array', 'max:20'],
            'features.*' => ['string', 'max:150'],
            'category' => ['required', Rule::enum(PlanCategory::class)],
            'is_public' => ['boolean'],
            'is_featured' => ['boolean'],
            'sort_order' => ['integer', 'min:0', 'max:10000'],
            'server_ids' => ['nullable', 'array'],
            'server_ids.*' => ['integer', 'distinct', Rule::exists('servers', 'id')],
            'prices' => ['nullable', 'array:'.$currency->value],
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

            $own = $this->ownLimits() !== null;
            $with = $own
                ? Server::query()->where('type', ServerType::Dpanel)->pluck('id')->all()
                : ServerPackage::query()->where('slug', $this->input('package_slug'))->pluck('server_id')->all();
            if (array_diff($this->serverIds(), $with) !== []) {
                $validator->errors()->add('server_ids', $own ? __('Only dPanel servers take limits that are set here.') : __('A chosen server does not have this package.'));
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

    /** @return array<string, int|bool>|null null when a package of the server is sold */
    public function ownLimits(): ?array
    {
        if (filled($this->input('package_slug'))) {
            return null;
        }
        $limits = [];
        foreach (array_keys(self::LIMITS) as $name) {
            $limits[$name] = $this->integer("limits.{$name}");
        }

        return [...$limits, 'enforce_storage' => $this->boolean('limits.enforce_storage'), 'block_bandwidth' => $this->boolean('limits.block_bandwidth')];
    }

    /** @return array{role: string, permissions: list<string>}|null null leaves the rights to dPanel */
    public function access(): ?array
    {
        if (filled($this->input('package_slug')) || ! $this->has('access.role')) {
            return null;
        }

        return ['role' => $this->string('access.role')->value(), 'permissions' => array_values(array_map(strval(...), (array) $this->input('access.permissions')))];
    }

    /** @return list<string> packages that belong to one plan */
    private function ownPackages(): array
    {
        return array_values(Plan::query()->whereNotNull('own_limits')->pluck('package_slug')->all());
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
