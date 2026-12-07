<?php

namespace App\Services\Payments;

use App\Models\GatewaySetting;
use App\Models\Payment;
use App\Models\Refund;

/** An online gateway that can also send money back. */
interface RefundingGateway extends OnlineGateway
{
    public function canRefund(Payment $payment): bool;

    /**
     * @throws GatewayException when it is not clear whether it was done
     */
    public function refund(Payment $payment, Refund $refund, GatewaySetting $setting): RefundResult;
}
