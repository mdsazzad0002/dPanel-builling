<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\Billing\PaymentRecorder;

/** Asks the gateway about a payment and stores the answer. */
class PaymentChecker
{
    public function __construct(private readonly GatewayManager $gateways, private readonly PaymentRecorder $recorder) {}

    /** @throws GatewayException */
    public function check(Payment $payment): Payment
    {
        $gateway = $this->gateways->online($payment->gateway);

        return $gateway === null || $payment->status === PaymentStatus::Completed ? $payment : $this->recorder->settle($payment, $gateway->check($payment, $this->gateways->setting($payment->gateway)));
    }

    /** The customer left and never paid. A late answer from the gateway still counts. */
    public function giveUp(Payment $payment): Payment
    {
        return $this->recorder->settle($payment, GatewayResult::failed('Not finished.'));
    }
}
