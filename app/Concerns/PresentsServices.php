<?php

namespace App\Concerns;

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
}
