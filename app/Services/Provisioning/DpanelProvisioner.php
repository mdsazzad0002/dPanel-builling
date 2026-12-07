<?php

namespace App\Services\Provisioning;

use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/** Hosting accounts on a dPanel server. */
class DpanelProvisioner implements Provisioner
{
    private readonly DpanelClient $client;

    public function __construct(private readonly Server $server)
    {
        $this->client = new DpanelClient($server);
    }

    public function provision(Service $service): ?int
    {
        return $this->client->provision($service->external_id, $service->user->name, $service->user->email, $service->package_slug)['user_id'];
    }

    public function changePackage(Service $service, string $package): void
    {
        $this->client->changePlan($service->external_id, $package);
    }

    public function suspend(Service $service): void
    {
        $this->client->suspend($service->external_id);
    }

    public function unsuspend(Service $service): ?int
    {
        // Never with provision: that is for new accounts.
        $userId = $this->client->unsuspend($service->external_id)['user_id'] ?? null;

        return is_int($userId) ? $userId : null;
    }

    public function terminate(Service $service): ?CarbonImmutable
    {
        try {
            $deleteAfter = $this->client->terminate($service->external_id)['delete_after'] ?? null;
        } catch (DpanelException $e) {
            // A failed one may never have got an account.
            if ($e->status !== 404 || ! $e->fromPanel) {
                throw $e;
            }

            return null;
        }

        return is_string($deleteAfter) ? Date::parse($deleteAfter)->utc()->toImmutable() : null;
    }

    public function changeOwner(Service $service, User $to): void
    {
        // For an account it knows, dPanel only changes what is different.
        $this->client->provision($service->external_id, $to->name, $to->email, $service->package_slug);
    }

    public function loginUrl(Service $service): string
    {
        $url = $this->client->loginUrl($service->external_id);
        $isSecure = str_starts_with($this->server->url, 'https://');

        return str_starts_with($url, 'https://') || (! $isSecure && str_starts_with($url, 'http://'))
            ? $url
            : throw new DpanelException('dPanel gave an unsafe login address.');
    }
}
