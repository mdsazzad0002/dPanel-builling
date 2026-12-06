<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $coupon_id
 * @property string|null $coupon_code
 * @property OrderStatus $status
 * @property Currency $currency
 * @property int $total
 * @property-read Collection<int, OrderItem> $items
 * @property-read Collection<int, DomainOrder> $domainOrders
 */
#[Fillable(['coupon_id', 'coupon_code', 'status', 'currency', 'total'])]
class Order extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'currency' => Currency::class, 'total' => 'integer'];
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<DomainOrder, $this> */
    public function domainOrders(): HasMany
    {
        return $this->hasMany(DomainOrder::class);
    }
}
