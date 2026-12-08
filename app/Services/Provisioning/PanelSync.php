<?php

namespace App\Services\Provisioning;

use App\Enums\BillingCycle;
use App\Enums\ServiceStatus;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingException;
use App\Services\Billing\ServerPicker;
use App\Support\Currencies;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Compares a dPanel server with what is sold here. The staff decide for each
 * account, website and package that is only on the panel: keep or remove.
 * Nothing is decided by itself.
 *
 * @phpstan-type Account array{user_id: int, name: string, email: string, role: string, external_id: string|null, plan_slug: string|null, status: string, delete_after: string|null, websites: int}
 * @phpstan-type Website array{id: string, domain: string, type: string, aliases: list<string>, owner_id: int|null, protected: bool}
 * @phpstan-type Package array{slug: string, name: string, accounts: int}
 * @phpstan-type Inventory array{accounts: Collection<int, Account>, websites: Collection<string, Website>, plans: Collection<string, Package>}
 * @phpstan-type Choices array{accounts?: list<array{user_id: int, email: string, action: string, plan_id?: int|null, cycle?: string|null, next_due_at?: string|null}>, websites?: list<array{id: string, domain: string, action: string, owner_id?: int|null}>, packages?: list<array{slug: string, action: string}>}
 */
class PanelSync
{
    public function __construct(private readonly ServerPicker $picker) {}

    /** @return Inventory */
    public function inventory(Server $server): array
    {
        $validator = Validator::make((new DpanelClient($server))->inventory(), [
            'accounts' => ['present', 'array', 'list'],
            'accounts.*.user_id' => ['required', 'integer'],
            'accounts.*.name' => ['present', 'string'],
            'accounts.*.email' => ['required', 'string', 'max:255'],
            'accounts.*.role' => ['required', 'string'],
            'accounts.*.external_id' => ['present', 'nullable', 'string'],
            'accounts.*.plan_slug' => ['present', 'nullable', 'string'],
            'accounts.*.status' => ['required', 'in:active,suspended,closed'],
            'accounts.*.delete_after' => ['present', 'nullable', 'string'],
            'accounts.*.websites' => ['required', 'integer'],
            'websites' => ['present', 'array', 'list'],
            'websites.*.id' => ['required', 'string', 'max:100'],
            'websites.*.domain' => ['required', 'string'],
            'websites.*.type' => ['required', 'string'],
            'websites.*.aliases' => ['present', 'array', 'list'],
            'websites.*.aliases.*' => ['string'],
            'websites.*.owner_id' => ['present', 'nullable', 'integer'],
            'websites.*.protected' => ['required', 'boolean'],
            'plans' => ['present', 'array', 'list'],
            'plans.*.slug' => ['required', 'string', 'max:100'],
            'plans.*.name' => ['required', 'string'],
            'plans.*.accounts' => ['required', 'integer'],
        ]);
        if ($validator->fails()) {
            throw new DpanelException('The list of the panel could not be read: '.$validator->errors()->first(), 200, true);
        }
        /** @var array{accounts: list<Account>, websites: list<Website>, plans: list<Package>} $data */
        $data = $validator->validated() + ['accounts' => [], 'websites' => [], 'plans' => []];

        return [
            'accounts' => collect($data['accounts'])->keyBy('user_id'),
            'websites' => collect($data['websites'])->keyBy('id'),
            'plans' => collect($data['plans'])->keyBy('slug'),
        ];
    }

    /**
     * @param  Inventory  $inventory
     * @return Collection<string, Service> by external ID
     */
    public function services(array $inventory): Collection
    {
        return Service::query()->with('user')->whereIn('external_id', $inventory['accounts']->pluck('external_id')->filter())->get()->keyBy('external_id')->toBase();
    }

    /**
     * Accounts first, so a website can go to one that is kept in the same
     * step; what is removed comes last. One that fails does not stop the others.
     *
     * @param  Choices  $choices
     * @return array{done: int, problems: list<string>}
     */
    public function apply(Server $server, array $choices, User $staff): array
    {
        $inventory = $this->inventory($server);
        $client = new DpanelClient($server);
        $done = 0;
        $problems = [];
        $attempt = function (string $label, callable $step) use (&$done, &$problems): void {
            try {
                $step();
                $done++;
            } catch (BillingException|ProvisioningException $e) {
                $problems[] = "{$label}: {$e->getMessage()}";
            } catch (LockTimeoutException) {
                $problems[] = "{$label}: ".__('Somebody else is doing this now.');
            }
        };
        $accounts = collect($choices['accounts'] ?? []);
        $websites = collect($choices['websites'] ?? []);
        $packages = collect($choices['packages'] ?? []);
        $mine = fn (array $choice): array => $this->same($inventory['accounts']->get($choice['user_id']), 'email', $choice['email']);

        foreach ($accounts->where('action', 'bill') as $choice) {
            $attempt($choice['email'], fn () => $this->import($server, $mine($choice), $choice, $staff));
        }
        foreach ($accounts->where('action', 'keep') as $choice) {
            $attempt($choice['email'], fn () => $this->keep($server, 'account', (string) $mine($choice)['user_id']));
        }
        foreach ($websites->whereIn('action', ['keep', 'give']) as $choice) {
            $attempt($choice['domain'], function () use ($server, $client, $choice, $inventory): void {
                $website = $this->same($inventory['websites']->get($choice['id']), 'domain', $choice['domain']);
                if ($choice['action'] === 'give') {
                    $client->giveWebsite($website['id'], $website['domain'], (int) ($choice['owner_id'] ?? 0));
                }
                $this->keep($server, 'website', $website['id']);
            });
        }
        foreach ($websites->where('action', 'remove') as $choice) {
            $attempt($choice['domain'], function () use ($server, $client, $choice, $inventory): void {
                $website = $this->same($inventory['websites']->get($choice['id']), 'domain', $choice['domain']);
                $client->removeWebsite($website['id'], $website['domain']);
                $server->keptItems()->where(['kind' => 'website', 'ref' => $website['id']])->delete();
            });
        }
        foreach ($accounts->where('action', 'remove') as $choice) {
            $attempt($choice['email'], function () use ($server, $client, $choice, $websites, $mine): void {
                $this->close($server, $client, $mine($choice), $websites);
            });
        }
        foreach ($packages as $choice) {
            $attempt($choice['slug'], fn () => $choice['action'] === 'keep'
                ? $this->keep($server, 'package', $choice['slug'])
                : $this->removePackage($server, $client, $choice['slug']));
        }

        return ['done' => $done, 'problems' => $problems];
    }

    /**
     * The customer is found by email, or made without a password: they log in
     * with a link or with "forgot password".
     *
     * @param  Account  $account
     * @param  array{plan_id?: int|null, cycle?: string|null, next_due_at?: string|null, ...}  $choice
     */
    private function import(Server $server, array $account, array $choice, User $staff): void
    {
        $plan = Plan::query()->whereHas('servers', fn ($query) => $query->whereKey($server->id))->find($choice['plan_id'] ?? null)
            ?? throw new BillingException(__('This plan is not sold on this server.'));
        $currency = Currencies::main();
        $cycle = BillingCycle::from((string) ($choice['cycle'] ?? ''));
        $price = $plan->priceIn($currency, $cycle) ?? throw new BillingException(__('This plan has no price for this cycle.'));

        Cache::lock("import:{$server->id}:{$account['user_id']}", 120)->block(5, function () use ($server, $account, $choice, $staff, $plan, $currency, $cycle, $price): void {
            // With an ID that nobody here knows, an earlier try stopped half way: go on with it.
            $externalId = $account['external_id'] ?? 'billing-'.Str::lower((string) Str::ulid());
            if (Service::query()->where('external_id', $externalId)->orWhere(fn ($query) => $query->where('server_id', $server->id)->where('panel_user_id', $account['user_id'])->where(Service::onServer(...)))->exists()) {
                throw new BillingException(__('This account is in billing already.'));
            }
            $customer = User::query()->where('email', Str::lower($account['email']))->first();
            if ($customer !== null && $this->picker->hasHosting($customer)) {
                throw new BillingException(__('This customer already has hosting. Each customer has one hosting package.'));
            }
            $suspended = (new DpanelClient($server))->adopt($account['user_id'], $account['email'], $externalId, $plan->package_slug);

            DB::transaction(function () use ($server, $account, $choice, $staff, $plan, $currency, $cycle, $price, $externalId, $suspended): void {
                $email = Str::lower($account['email']);
                $user = User::query()->where('email', $email)->first() ?? User::query()->create(['name' => $account['name'] ?: $email, 'email' => $email]);
                $service = new Service([
                    'plan_id' => $plan->id, 'server_id' => $server->id, 'external_id' => $externalId, 'panel_user_id' => $account['user_id'],
                    'plan_name' => $plan->name, 'package_slug' => $plan->package_slug, 'cycle' => $cycle, 'currency' => $currency, 'amount' => $price->amount,
                    'status' => $suspended ? ServiceStatus::Suspended : ServiceStatus::Active, 'suspend_reason' => $suspended ? 'It was suspended on the panel.' : null,
                    'activated_at' => now(), 'next_due_at' => CarbonImmutable::parse((string) ($choice['next_due_at'] ?? '')),
                ]);
                $service->user_id = $user->id;
                $service->save();
                $service->events()->create(['user_id' => $staff->id, 'action' => 'imported']);
                $server->keptItems()->where(['kind' => 'account', 'ref' => (string) $account['user_id']])->delete();
            });
        });
    }

    /**
     * @param  Account  $account
     * @param  Collection<int, array{id: string, domain: string, action: string, owner_id?: int|null}>  $websites
     */
    private function close(Server $server, DpanelClient $client, array $account, Collection $websites): void
    {
        if ($account['external_id'] !== null && Service::query()->where('external_id', $account['external_id'])->exists()) {
            throw new BillingException(__('This account is in billing. Terminate its service instead.'));
        }
        // As it is now: some may just have gone to another account.
        $owned = $this->inventory($server)['websites']->where('owner_id', $account['user_id']);
        $kept = $owned->whereIn('id', [...$server->keptItems()->where('kind', 'website')->pluck('ref'), ...$websites->whereIn('action', ['keep', 'give'])->pluck('id')]);
        if ($kept->isNotEmpty()) {
            throw new BillingException(__('It has websites you keep: :domains. Give them to another account first.', ['domains' => $kept->pluck('domain')->implode(', ')]));
        }
        $client->closeAccount($account['user_id'], $account['email'], $account['external_id']);
        $server->keptItems()->where(['kind' => 'account', 'ref' => (string) $account['user_id']])->delete();
    }

    private function removePackage(Server $server, DpanelClient $client, string $slug): void
    {
        if (Plan::query()->where('package_slug', $slug)->exists()) {
            throw new BillingException(__('A plan sells this package. Delete or change that plan first.'));
        }
        if ($server->services()->where('package_slug', $slug)->where(Service::onServer(...))->exists()) {
            throw new BillingException(__('Customers still have this package.'));
        }
        $client->deletePlan($slug);
        $server->packages()->where('slug', $slug)->delete();
        $server->keptItems()->where(['kind' => 'package', 'ref' => $slug])->delete();
    }

    private function keep(Server $server, string $kind, string $ref): void
    {
        $server->keptItems()->firstOrCreate(['kind' => $kind, 'ref' => $ref]);
    }

    /**
     * What the staff saw is still the same thing.
     *
     * @template T of array
     *
     * @param  T|null  $item
     * @return T
     */
    private function same(?array $item, string $key, string $seen): array
    {
        return $item !== null && $item[$key] === $seen ? $item : throw new BillingException(__('This changed on the panel. Look at the list again.'));
    }
}
