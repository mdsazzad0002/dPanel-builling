<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\Currency;
use App\Enums\ServiceStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's hosting account on a dPanel server. Only
 * App\Services\Provisioning\ServiceManager changes its status.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $plan_id
 * @property int|null $server_id
 * @property string $external_id
 * @property int|null $panel_user_id
 * @property string $plan_name
 * @property string $package_slug
 * @property BillingCycle $cycle
 * @property Currency $currency
 * @property int $amount what each cycle costs, without tax
 * @property ServiceStatus $status
 * @property string|null $suspend_reason
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $next_due_at
 * @property CarbonImmutable|null $delete_after
 * @property CarbonImmutable $created_at
 * @property-read User $user
 * @property-read Server|null $server
 */
#[Fillable(['plan_id', 'server_id', 'external_id', 'panel_user_id', 'plan_name', 'package_slug', 'cycle', 'currency', 'amount', 'status', 'suspend_reason', 'activated_at', 'next_due_at', 'delete_after'])]
class Service extends Model
{
    /** dPanel deletes once a day, so the email is free a little after `delete_after`. */
    private const PURGE_DAYS = 2;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'panel_user_id' => 'integer',
            'cycle' => BillingCycle::class,
            'currency' => Currency::class,
            'amount' => 'integer',
            'status' => ServiceStatus::class,
            'activated_at' => 'datetime',
            'next_due_at' => 'datetime',
            'delete_after' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<ServiceEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ServiceEvent::class);
    }

    /** Terminated, and dPanel still keeps the data. */
    public function canBeRestored(): bool
    {
        return $this->status === ServiceStatus::Suspended
            || ($this->status === ServiceStatus::Terminated && ($this->delete_after?->isFuture() ?? false));
    }

    /**
     * Something in it was paid for and did not work.
     *
     * @param  Builder<covariant self>  $query
     */
    public static function needingAttention(Builder $query): void
    {
        $query->where('status', '!=', ServiceStatus::Terminated)->whereHas('orderItems', OrderItem::withProblem(...));
    }

    /**
     * Still has an account (and so its email) on its server.
     *
     * @param  Builder<covariant self>  $query
     */
    public static function onServer(Builder $query): void
    {
        $query->where('status', '!=', ServiceStatus::Terminated)->orWhere('delete_after', '>', now()->subDays(self::PURGE_DAYS));
    }
}
