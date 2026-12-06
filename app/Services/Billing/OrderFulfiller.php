<?php

namespace App\Services\Billing;

use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use App\Enums\ServiceStatus;
use App\Jobs\FulfilOrderItem;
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
    }
}
