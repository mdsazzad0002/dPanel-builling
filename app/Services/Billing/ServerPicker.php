<?php

namespace App\Services\Billing;

use App\Enums\ServerStatus;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds the server for a new order before anyone pays. dPanel allows one
 * account per email on a server, so a customer never gets the same one twice.
 * A Proxmox server needs a free address in its pool for every new VPS.
 */
class ServerPicker
{
    /** Call it in a transaction: the rows stay locked until the order is saved. */
    public function pick(Plan $plan, User $user): Server
    {
        $servers = $plan->servers()->where('is_active', true)->where('status', '!=', ServerStatus::Down)
            ->whereHas('packages', fn (Builder $query) => $query->where('slug', $plan->package_slug))
            ->orderBy('servers.id')->lockForUpdate()->get();

        $accounts = OrderItem::holdingPlace()->whereIn('server_id', $servers->modelKeys())->selectRaw('server_id, count(*) as total')->groupBy('server_id')->pluck('total', 'server_id');
        $own = OrderItem::holdingPlace()->whereHas('order', fn (Builder $query) => $query->where('user_id', $user->id))->pluck('server_id');

        $withRoom = $servers->filter(fn (Server $server) => ($server->max_accounts === null || (int) $accounts->get($server->id, 0) < $server->max_accounts)
            && (! $server->isProxmox() || $this->freeAddresses($server) > 0));
        $server = $withRoom->reject(fn (Server $server) => ! $server->isProxmox() && $own->contains($server->id))
            ->sortBy(fn (Server $server) => (int) $accounts->get($server->id, 0))->first();

        return $server ?? throw new BillingException($withRoom->isEmpty()
            ? __('This plan is sold out right now. Please try again later.')
            : __('You already have hosting, or an unpaid order, on the server of this plan. Pay or cancel that order first, upgrade the hosting you have, or contact us to get closed hosting back.'));
    }

    /** Addresses not taken, and not promised to an order that has no VPS yet. */
    private function freeAddresses(Server $server): int
    {
        $free = $server->ipAddresses()->whereNull('service_id')->count();
        $waiting = OrderItem::holdingPlace()->where('server_id', $server->id)
            ->where(fn (Builder $query) => $query->whereNull('service_id')->orWhereDoesntHave('service.ipAddress'))->count();

        return $free - $waiting;
    }
}
