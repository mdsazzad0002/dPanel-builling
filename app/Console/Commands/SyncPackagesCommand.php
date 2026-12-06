<?php

namespace App\Console\Commands;

use App\Enums\ServerType;
use App\Jobs\SyncServerPackages;
use App\Models\Server;
use Illuminate\Console\Command;

class SyncPackagesCommand extends Command
{
    protected $signature = 'billing:sync-packages';

    protected $description = 'Queue a package sync for every active server';

    public function handle(): int
    {
        // Packages of a Proxmox server are made here, not synced.
        $servers = Server::query()->where('is_active', true)->where('type', ServerType::Dpanel)->get();
        $servers->each(fn (Server $server) => SyncServerPackages::dispatch($server));
        $this->info("Queued {$servers->count()} sync(s).");

        return self::SUCCESS;
    }
}
