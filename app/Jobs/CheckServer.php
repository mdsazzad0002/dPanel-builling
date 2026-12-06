<?php

namespace App\Jobs;

use App\Models\Server;
use App\Services\Monitoring\ServerMonitor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The next scheduled check comes soon enough, so a failed one is not retried. */
class CheckServer implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public int $uniqueFor = 300;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly Server $server) {}

    public function uniqueId(): string
    {
        return (string) $this->server->id;
    }

    public function handle(ServerMonitor $monitor): void
    {
        if ($this->server->is_active) {
            $monitor->check($this->server);
        }
    }
}
