<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;

final readonly class GatewayResult
{
    private function __construct(
        public PaymentStatus $status,
        public ?string $transactionId = null,
        public ?int $amount = null,
        public ?string $currency = null,
        public ?string $note = null,
    ) {}

    public static function pending(?string $transactionId = null): self
    {
        return new self(PaymentStatus::Pending, $transactionId);
    }

    public static function failed(?string $note = null): self
    {
        return new self(PaymentStatus::Failed, note: $note);
    }

    /** @param string $amount as the gateway writes it, such as "19.90" */
    public static function paid(string $transactionId, string $amount, string $currency): self
    {
        return new self(PaymentStatus::Completed, $transactionId, self::minor($amount), $currency);
    }

    /** The money is there, but a person must look at it first. */
    public static function review(string $transactionId, string $amount, string $currency, string $note): self
    {
        return new self(PaymentStatus::Review, $transactionId, self::minor($amount), $currency, $note);
    }

    private static function minor(string $amount): int
    {
        if (! is_numeric($amount)) {
            throw new GatewayException("Not an amount: {$amount}");
        }

        // Exact for any amount we can store; gateways differ in how many zeros they add.
        return (int) round((float) $amount * 100);
    }
}
