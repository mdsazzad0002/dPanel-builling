<?php

namespace App\Services\Provisioning;

use App\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Copies a server's package list here. Packages it no longer has are removed. */
class PackageSync
{
    /** @return int how many packages the server has */
    public function sync(Server $server): int
    {
        if ($server->isProxmox()) {
            throw new ProxmoxException('VPS packages are made on the server page, not synced.', 422, true);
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
