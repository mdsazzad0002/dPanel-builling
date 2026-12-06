<?php

namespace App\Services\Payments;

use App\Enums\Currency;
use App\Services\Billing\PaymentRecorder;

/** The customer sends the money themselves; the staff check that it arrived. */
class ManualGateway implements PaymentGateway
{
    public function key(): string
    {
        return PaymentRecorder::MANUAL;
    }

    public function name(): string
    {
        return 'Manual payment';
    }

    public function currencies(): array
    {
        return Currency::cases();
    }

    public function fields(): array
    {
        return [['name' => 'instructions', 'label' => 'How to pay (bank account, bKash or Nagad number)', 'type' => 'textarea']];
    }
}
