<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Either a percentage, or an amount in one currency.
 *
 * @property int $id
 * @property string $code upper case
 * @property int|null $percent
 * @property int|null $amount in paisa or cents
 * @property Currency|null $currency
 * @property CarbonImmutable|null $expires_at
 * @property int|null $max_uses
 * @property bool $once_per_client
 * @property bool $is_active
 */
#[Fillable(['code', 'percent', 'amount', 'currency', 'expires_at', 'max_uses', 'once_per_client', 'is_active'])]
class Coupon extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'percent' => 'integer',
            'amount' => 'integer',
            'currency' => Currency::class,
            'expires_at' => 'datetime',
            'max_uses' => 'integer',
            'once_per_client' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Orders that use it up; a cancelled order gives its use back.
     *
     * @return HasMany<Order, $this>
     */
    public function uses(): HasMany
    {
        return $this->hasMany(Order::class)->where('status', '!=', OrderStatus::Cancelled);
    }

    /** @return Builder<self> */
    public static function withCode(string $code): Builder
    {
        return self::query()->where('code', mb_strtoupper(trim($code)));
    }

    /** Why this customer cannot use it now (a text to translate), or null. */
    public function problemFor(User $user, Currency $currency): ?string
    {
        return match (true) {
            ! $this->is_active => 'This coupon is not valid.',
            $this->expires_at?->isPast() ?? false => 'This coupon has expired.',
            $this->currency !== null && $this->currency !== $currency => 'This coupon is for another currency.',
            $this->max_uses !== null && $this->uses()->count() >= $this->max_uses => 'This coupon has been used up.',
            $this->once_per_client && $this->uses()->where('user_id', $user->id)->exists() => 'You have already used this coupon.',
            default => null,
        };
    }

    public function discountOn(int $subtotal): int
    {
        return $this->percent !== null
            ? intdiv($subtotal * $this->percent + 50, 100)
            : min((int) $this->amount, $subtotal);
    }
}
