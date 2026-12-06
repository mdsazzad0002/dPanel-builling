<?php

namespace App\Console\Commands;

use App\Enums\ServerType;
use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Services\Billing\BillingException;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceManager;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class PurgeVpsCommand extends Command
{
    protected $signature = 'billing:purge-vps';

    protected $description = 'Delete the virtual servers of terminated services whose days to restore are over';

    public function handle(ServiceManager $services): int
    {
        $due = Service::query()->where('status', ServiceStatus::Terminated)->whereNotNull('vm_id')
            ->where('delete_after', '<=', now())
            ->whereHas('server', fn (Builder $query) => $query->where('type', ServerType::Proxmox))
            ->get();

        $failed = 0;
        foreach ($due as $service) {
            try {
                $services->purgeVps($service);
            } catch (BillingException|ProvisioningException $e) {
                // Tried again at the next run.
                $failed++;
                $this->warn("Service {$service->id}: {$e->getMessage()}");
            }
        }
        $this->info('Deleted '.($due->count() - $failed).' virtual server(s).');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
