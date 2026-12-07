<?php

namespace App\Concerns;

use App\Models\ServiceTransfer;

trait PresentsTransfers
{
    /** @return array<string, mixed> `TransferRow` in resources/js/types/transfer.ts; needs `fromServer`, `toServer` and `extraServer` */
    protected function transferRow(ServiceTransfer $transfer): array
    {
        return [
            ...$transfer->only(['id', 'status', 'error']),
            'from' => $transfer->fromServer?->name,
            'to' => $transfer->toServer?->name,
            // Null while the websites are still looked up.
            'sites' => $transfer->sites === null ? null : array_map(fn (array $site) => [
                'kind' => $site['kind'] ?? 'website', 'domain' => $site['domain'], 'status' => $site['status'], 'note' => $site['note'],
                'percent' => ($site['total'] ?? 0) > 0 ? intdiv(100 * ($site['next'] ?? 0), $site['total']) : null,
            ], $transfer->sites),
            // The account that is not used and could not be closed.
            'to_close' => $transfer->hasAccountToClose() ? $transfer->extraServer?->name : null,
            'created_at' => $transfer->created_at->toIso8601String(),
            'finished_at' => $transfer->finished_at?->toIso8601String(),
        ];
    }
}
