<?php

namespace App\Services\Payments;

use App\Enums\Currency;

/**
 * A way to pay. To add one, write a class that implements this (or
 * OnlineGateway) and list it in config/billing.php; the settings form and the
 * invoice page follow by themselves.
 */
interface PaymentGateway
{
    /** Stored with every payment and used in the webhook URL, so it never changes. */
    public function key(): string;

    public function name(): string;

    /** @return list<Currency> what it can take at all; an administrator may choose fewer */
    public function currencies(): array;

    /**
     * What an administrator has to fill in. A `secret` never goes back to the browser.
     *
     * @return list<array{name: string, label: string, type: 'text'|'secret'|'textarea'}>
     */
    public function fields(): array;
}
