<?php

namespace App\Concerns;

use App\Enums\ServiceStatus;
use App\Models\Service;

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
}
