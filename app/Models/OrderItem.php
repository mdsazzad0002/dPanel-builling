<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The plan as it was when it was ordered.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $plan_id
 * @property int|null $server_id
 * @property string $plan_name
 * @property string $package_slug
 * @property BillingCycle $cycle
 * @property int $amount
 * @property int $setup_fee
 * @property array{os?: string, hostname?: string}|null $options chosen at checkout
 * @property OrderItemKind $kind
 * @property int|null $service_id made when the order is paid
 * @property CarbonImmutable|null $fulfilled_at
 * @property string|null $error why it waits for the staff
 * @property-read Service|null $service
 * @property-read Server|null $server
 * @property-read Order $order
 */
#[Fillable(['plan_id', 'server_id', 'plan_name', 'package_slug', 'cycle', 'amount', 'setup_fee', 'options', 'kind', 'service_id', 'fulfilled_at', 'error'])]
class OrderItem extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['kind' => 'new'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cycle' => BillingCycle::class,
            'amount' => 'integer',
            'setup_fee' => 'integer',
            'options' => 'array',
            'kind' => OrderItemKind::class,
            'fulfilled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Paid for, but it did not work.
     *
     * @param  Builder<covariant self>|HasMany<self, Service>  $query
     */
    public static function withProblem(Builder|HasMany $query): void
    {
        $query->whereNotNull('error')->whereNull('fulfilled_at')
            ->whereHas('order', fn (Builder $query) => $query->where('status', OrderStatus::Paid));
    }

    /**
     * Waits for its payment, or is paid and not done yet.
     *
     * @param  Builder<covariant self>|HasMany<self, Service>  $query
     */
    public static function open(Builder|HasMany $query): void
    {
        $query->whereNull('fulfilled_at')->whereHas('order', fn (Builder $query) => $query->where('status', '!=', OrderStatus::Cancelled));
    }

    /**
     * Orders that hold a place on their server: not paid yet, or with an account that still exists.
     *
     * @return Builder<self>
     */
    public static function holdingPlace(): Builder
    {
        return self::query()->where('kind', OrderItemKind::New)
            ->whereHas('order', fn (Builder $query) => $query->where('status', '!=', OrderStatus::Cancelled))
            ->where(fn (Builder $query) => $query->whereNull('service_id')->orWhereHas('service', fn (Builder $query) => $query->where(Service::onServer(...))));
    }
}
