<?php

namespace App\Console\Commands;

use App\Enums\DomainStatus;
use App\Models\Domain;
use App\Services\Domains\DomainManager;
use App\Services\Domains\RegistrarException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class SyncDomainsCommand extends Command
{
    protected $signature = 'billing:sync-domains';

    protected $description = 'Take over end dates and finished transfers from the registrars';

    public function handle(DomainManager $domains): int
    {
        $query = Domain::query()->where(fn (Builder $query) => $query->where('status', DomainStatus::Transferring)
            ->orWhere(fn (Builder $query) => $query->whereIn('status', [DomainStatus::Active, DomainStatus::Expired])
                ->where(fn (Builder $query) => $query->whereNull('synced_at')->orWhere('synced_at', '<', now()->subHours(20)))));

        $failed = 0;
        foreach ($query->lazyById(100) as $domain) {
            try {
                $domains->sync($domain);
            } catch (RegistrarException $e) {
                $failed++;
                $this->warn("{$domain->name}: {$e->getMessage()}");
            }
        }
        if ($failed > 0) {
            report(new RegistrarException("{$failed} domains could not be compared with their registrar."));
        }

        return self::SUCCESS;
    }
}
