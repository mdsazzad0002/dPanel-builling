<?php

namespace App\Models;

use App\Enums\RefundStatus;
use App\Enums\RefundTo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money of a payment that went back. Only App\Services\Billing\Refunder makes and changes it.
 *
 * @property int $id
 * @property int $payment_id
 * @property RefundTo $to
 * @property RefundStatus $status
 * @property int $amount in the currency of the payment
 * @property string $reference
 * @property string|null $external_id
 * @property string|null $reason
 * @property string|null $problem
 * @property int|null $created_by
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 * @property-read Payment $payment
 */
#[Fillable(['to', 'status', 'amount', 'reference', 'external_id', 'reason', 'problem', 'created_by', 'completed_at'])]
class Refund extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['to' => RefundTo::class, 'status' => RefundStatus::class, 'amount' => 'integer', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
