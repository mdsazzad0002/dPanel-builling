<?php

namespace App\Services\Billing;

use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use App\Enums\ServiceStatus;
use App\Jobs\FulfilDomainOrder;
use App\Jobs\FulfilOrderItem;
use App\Models\Domain;
use App\Models\Order;
use App\Models\Service;
use Illuminate\Support\Str;

/** Call it in the transaction that marks the invoice as paid. */
class OrderFulfiller
{
    public function paid(Order $order): void
    {
        $order->update(['status' => OrderStatus::Paid]);

        foreach ($order->items as $item) {
            if ($item->kind === OrderItemKind::New && $item->service_id === null) {
                $service = new Service([
                    'plan_id' => $item->plan_id,
                    'server_id' => $item->server_id,
                    'external_id' => 'billing-'.Str::lower((string) Str::ulid()),
                    'plan_name' => $item->plan_name,
                    'package_slug' => $item->package_slug,
                    'os' => $item->options['os'] ?? null,
                    'hostname' => $item->options['hostname'] ?? null,
                    'cycle' => $item->cycle,
                    'currency' => $order->currency,
                    'amount' => $item->amount,
                    'status' => ServiceStatus::Pending,
                ]);
                $service->user_id = $order->user_id;
                $service->save();
                $item->update(['service_id' => $service->id]);
            }
            FulfilOrderItem::dispatch($item)->afterCommit();
        }

        foreach ($order->domainOrders as $item) {
            if ($item->action !== DomainAction::Renew && $item->domain_id === null) {
                $domain = new Domain([
                    'tld_id' => $item->tld_id,
                    'name' => $item->name,
                    'registrar' => $item->registrar,
                    'status' => DomainStatus::Pending,
                    'currency' => $order->currency,
                ]);
                $domain->user_id = $order->user_id;
                $domain->save();
                $item->update(['domain_id' => $domain->id]);
            }
            FulfilDomainOrder::dispatch($item)->afterCommit();
        }
    }
}
