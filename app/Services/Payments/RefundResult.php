<?php

namespace App\Services\Payments;

use App\Enums\RefundStatus;

final readonly class RefundResult
{
    private function __construct(public RefundStatus $status, public ?string $externalId = null, public ?string $problem = null) {}

    public static function done(string $externalId): self
    {
        return new self(RefundStatus::Completed, $externalId);
    }

    /** The gateway took it, but it is not finished. */
    public static function pending(?string $externalId, string $problem): self
    {
        return new self(RefundStatus::Pending, $externalId, $problem);
    }

    /** Certainly nothing was sent back. */
    public static function refused(string $problem): self
    {
        return new self(RefundStatus::Failed, problem: $problem);
    }
}
