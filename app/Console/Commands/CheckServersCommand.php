<?php

namespace App\Console\Commands;

use App\Jobs\CheckServer;
use App\Models\Server;
use Illuminate\Console\Command;

class CheckServersCommand extends Command
{
    protected $signature = 'billing:check-servers';

    protected $description = 'Queue a health check for every active server';

    public function handle(): int
    {
        $servers = Server::query()->where('is_active', true)->get();
        $servers->each(fn (Server $server) => CheckServer::dispatch($server));
        $this->info("Queued {$servers->count()} check(s).");

        return self::SUCCESS;
    }
}
