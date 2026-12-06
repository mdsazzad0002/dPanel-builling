<?php

namespace App\Services\Payments;

use App\Models\GatewaySetting;
use App\Models\Payment;
use Illuminate\Http\Request;

/** A gateway that takes the customer to its own page. */
interface OnlineGateway extends PaymentGateway
{
    /** @throws GatewayException */
    public function start(Payment $payment, GatewaySetting $setting): GatewayCheckout;

    /**
     * Asks the gateway how the payment is. What a browser or a webhook says is
     * never believed; it is only a reason to call this.
     *
     * @throws GatewayException when there is no clear answer
     */
    public function check(Payment $payment, GatewaySetting $setting): GatewayResult;

    /** Our reference or the gateway's checkout ID in a webhook, or null if it is about something else. */
    public function webhookReference(Request $request): ?string;
}
