<?php

namespace App\Services\Payments;

final readonly class GatewayCheckout
{
    public function __construct(public string $url, public ?string $externalId = null) {}
}
