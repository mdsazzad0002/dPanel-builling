<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\TransferStatus;
use App\Jobs\FulfilDomainOrder;
use App\Jobs\FulfilOrderItem;
use App\Jobs\RunServiceTransfer;
use App\Models\DomainOrder;
use App\Models\OrderItem;
use App\Models\ServiceTransfer;
use Illuminate\Console\Command;

class FulfilOrdersCommand extends Command
{
    protected $signature = 'billing:fulfil-orders';

    protected $description = 'Queue paid orders and moves that are not done yet, in case a job got lost';

    public function handle(): int
    {
        // Those with an error wait for the staff. A job that still runs is unique, so it is not doubled.
        OrderItem::query()->whereNull('fulfilled_at')->whereNull('error')->whereNotNull('service_id')
            ->where('updated_at', '<', now()->subMinutes(10))
            ->whereHas('order', fn ($query) => $query->where('status', OrderStatus::Paid))
            ->get()->each(fn (OrderItem $item) => FulfilOrderItem::dispatch($item));
        DomainOrder::query()->whereNull('fulfilled_at')->whereNull('error')->whereNotNull('domain_id')
            ->where('updated_at', '<', now()->subMinutes(10))
            ->whereHas('order', fn ($query) => $query->where('status', OrderStatus::Paid))
            ->get()->each(fn (DomainOrder $item) => FulfilDomainOrder::dispatch($item));

        // It is updated with every piece of the work.
        ServiceTransfer::query()->where('status', TransferStatus::Running)->where('updated_at', '<', now()->subMinutes(10))
            ->get()->each(fn (ServiceTransfer $transfer) => RunServiceTransfer::dispatch($transfer));

        return self::SUCCESS;
    }
}
