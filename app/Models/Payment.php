<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One try to pay an invoice. Only App\Services\Billing\PaymentRecorder changes its status.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $gateway
 * @property string $reference
 * @property string|null $external_id
 * @property string|null $transaction_id
 * @property string|null $customer_reference
 * @property PaymentStatus $status
 * @property Currency $currency
 * @property int $amount
 * @property int $refunded
 * @property string|null $note
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable $created_at
 * @property-read Invoice $invoice
 * @property-read Collection<int, Refund> $refunds
 */
#[Fillable(['gateway', 'reference', 'external_id', 'transaction_id', 'customer_reference', 'status', 'currency', 'amount', 'refunded', 'note', 'decided_by', 'decided_at', 'paid_at'])]
class Payment extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'currency' => Currency::class,
            'amount' => 'integer',
            'refunded' => 'integer',
            'decided_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
