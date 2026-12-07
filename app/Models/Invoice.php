<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * `seller` and `client` are copies, so an old invoice never changes.
 *
 * @property int $id
 * @property string $number
 * @property int $user_id
 * @property int|null $order_id
 * @property InvoiceStatus $status
 * @property Currency $currency
 * @property int $subtotal
 * @property int $discount
 * @property string|null $tax_name
 * @property int $tax_rate hundredths of a percent
 * @property int $tax
 * @property int $total
 * @property array<string, string|null> $seller
 * @property array<string, string|null> $client
 * @property CarbonImmutable|null $due_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable $created_at
 * @property-read User $user
 * @property-read Order|null $order
 * @property-read Collection<int, InvoiceItem> $items
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, InvoiceNotice> $notices
 */
#[Fillable(['number', 'order_id', 'status', 'currency', 'subtotal', 'discount', 'tax_name', 'tax_rate', 'tax', 'total', 'seller', 'client', 'due_at', 'paid_at'])]
class Invoice extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'currency' => Currency::class,
            'subtotal' => 'integer',
            'discount' => 'integer',
            'tax_rate' => 'integer',
            'tax' => 'integer',
            'total' => 'integer',
            'seller' => 'array',
            'client' => 'array',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Without what went back. */
    public function paidAmount(): int
    {
        $sums = $this->payments()->where('status', PaymentStatus::Completed)->toBase()->selectRaw('sum(amount) as amount, sum(refunded) as refunded')->first();

        return (int) $sums?->amount - (int) $sums?->refunded;
    }

    /** What is still to be paid. */
    public function balance(): int
    {
        return $this->status === InvoiceStatus::Unpaid ? max(0, $this->total - $this->paidAmount()) : 0;
    }

    /** @return HasMany<InvoiceNotice, $this> */
    public function notices(): HasMany
    {
        return $this->hasMany(InvoiceNotice::class);
    }

    /**
     * A customer says it is paid, and the staff have to look.
     *
     * @param  Builder<Invoice>  $query
     */
    public static function toCheck(Builder $query): void
    {
        $query->whereHas('payments', fn (Builder $query) => $query->where('status', PaymentStatus::Review));
    }
}
