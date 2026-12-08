<?php

namespace App\Concerns;

use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Services\Provisioning\DpanelClient;
use App\Services\Provisioning\ProvisioningException;
use Inertia\DeferProp;
use Inertia\Inertia;

trait PresentsServices
{
    /** @return array<string, mixed> `ServiceRow` in resources/js/types/service.ts */
    protected function serviceRow(Service $service): array
    {
        return [
            ...$service->only(['id', 'plan_name', 'status', 'cycle', 'currency', 'amount']),
            'next_due_at' => $service->next_due_at?->toIso8601String(),
            'created_at' => $service->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> `CustomerServiceRow`; needs `server` */
    protected function customerServiceRow(Service $service): array
    {
        return [
            ...$this->serviceRow($service),
            // That the staff have something to fix is not the customer's problem.
            'status' => $service->status === ServiceStatus::Failed ? ServiceStatus::Pending : $service->status,
            'has_panel' => $service->status === ServiceStatus::Active && $service->server !== null && ! $service->isVps(),
        ];
    }

    /**
     * What the account uses now, asked from dPanel after the page is shown.
     * Null when there is nothing to ask.
     */
    protected function usageOf(Service $service): ?DeferProp
    {
        $server = $service->server;
        if ($server === null || $server->isProxmox() || ! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            return null;
        }

        return Inertia::defer(function () use ($server, $service): array {
            try {
                return ['account' => (new DpanelClient($server))->usage([$service->external_id])[$service->external_id] ?? null];
            } catch (ProvisioningException) {
                // The server page and the monitor report a server that is down.
                return ['account' => null];
            }
        });
    }
}
