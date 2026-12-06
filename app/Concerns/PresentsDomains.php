<?php

namespace App\Concerns;

use App\Models\Domain;

trait PresentsDomains
{
    /** @return array<string, mixed> `DomainRow` in resources/js/types/domain.ts */
    protected function domainRow(Domain $domain): array
    {
        return [
            ...$domain->only(['id', 'name', 'status', 'auto_renew']),
            'expires_at' => $domain->expires_at?->toIso8601String(),
            'created_at' => $domain->created_at->toIso8601String(),
        ];
    }
}
