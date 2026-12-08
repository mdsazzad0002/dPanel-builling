<?php

namespace App\Services\Provisioning;

use App\Enums\ServerType;
use App\Models\Plan;
use App\Models\Server;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Our own packages go to the server; then the server's list is copied here.
 * Packages it no longer has are removed.
 */
class PackageSync
{
    /**
     * Sends the limits of a plan to its servers and to those that still host it.
     *
     * @return list<string> what went wrong, one a server
     */
    public function send(Plan $plan): array
    {
        if ($plan->own_limits === null) {
            return [];
        }
        $errors = [];
        foreach (Server::query()->where('is_active', true)->where('type', ServerType::Dpanel)->where(fn (Builder $query) => $query
            ->whereHas('plans', fn (Builder $query) => $query->whereKey($plan->id))
            ->orWhereHas('packages', fn (Builder $query) => $query->where('slug', $plan->package_slug)))->get() as $server) {
            try {
                $this->put($server, $plan, $plan->own_limits);
            } catch (ProvisioningException $e) {
                $errors[] = "{$server->name}: {$e->getMessage()}";
            }
        }

        return $errors;
    }

    /** @param array<string, int|bool> $limits */
    private function put(Server $server, Plan $plan, array $limits): void
    {
        (new DpanelClient($server))->savePlan($plan->package_slug, $plan->name, $limits, $plan->access);
        $server->packages()->updateOrCreate(['slug' => $plan->package_slug], ['name' => $plan->name, ...Arr::only($limits, ['storage_mb', 'websites', 'databases', 'mailboxes', 'bandwidth_gb'])]);
    }

    /** @return int how many packages the server has */
    public function sync(Server $server): int
    {
        if ($server->isProxmox()) {
            throw new ProxmoxException('VPS packages are made on the server page, not synced.', 422, true);
        }
        $plans = Plan::query()->whereNotNull('own_limits')->where(fn (Builder $query) => $query
            ->whereHas('servers', fn (Builder $query) => $query->whereKey($server->id))
            ->orWhereIn('package_slug', $server->packages()->select('slug')))->get();
        foreach ($plans as $plan) {
            $this->put($server, $plan, $plan->own_limits ?? []);
        }

        $answer = (new DpanelClient($server))->plans();
        $validator = Validator::make($answer, [
            'plans' => ['present', 'array', 'list'],
            'plans.*.slug' => ['required', 'string', 'max:100', 'distinct'],
            'plans.*.name' => ['required', 'string', 'max:255'],
            ...array_fill_keys(
                ['plans.*.max_storage_mb', 'plans.*.max_websites', 'plans.*.max_databases', 'plans.*.max_mailboxes', 'plans.*.max_bandwidth_gb'],
                ['required', 'integer', 'min:0', 'max:4294967295'],
            ),
        ]);
        if ($validator->fails()) {
            throw new DpanelException('The package list could not be read: '.$validator->errors()->first(), 200, true);
        }

        /** @var list<array<string, mixed>> $packages */
        $packages = $answer['plans'];
        DB::transaction(function () use ($server, $packages): void {
            $server->packages()->whereNotIn('slug', array_column($packages, 'slug'))->delete();
            foreach ($packages as $package) {
                $server->packages()->updateOrCreate(['slug' => $package['slug']], [
                    'name' => $package['name'],
                    'storage_mb' => $package['max_storage_mb'],
                    'websites' => $package['max_websites'],
                    'databases' => $package['max_databases'],
                    'mailboxes' => $package['max_mailboxes'],
                    'bandwidth_gb' => $package['max_bandwidth_gb'],
                ]);
            }
            $server->forceFill(['packages_synced_at' => now()])->save();
        });

        return count($packages);
    }
}
