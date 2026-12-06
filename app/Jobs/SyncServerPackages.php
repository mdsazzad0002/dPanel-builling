<?php

namespace App\Jobs;

use App\Models\Server;
use App\Services\Provisioning\PackageSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncServerPackages implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 300;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly Server $server) {}

    public function handle(PackageSync $sync): void
    {
        $sync->sync($this->server);
    }
}
