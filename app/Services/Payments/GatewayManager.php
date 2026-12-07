<?php

namespace App\Services\Payments;

use App\Enums\Currency;
use App\Models\GatewaySetting;
use App\Support\Currencies;

class GatewayManager
{
    /** @return array<string, PaymentGateway> by key */
    public function all(): array
    {
        $gateways = [];
        foreach ((array) config('billing.gateways') as $class) {
            $gateway = app($class);
            assert($gateway instanceof PaymentGateway);
            $gateways[$gateway->key()] = $gateway;
        }

        return $gateways;
    }

    public function online(string $key): ?OnlineGateway
    {
        $gateway = $this->all()[$key] ?? null;

        return $gateway instanceof OnlineGateway ? $gateway : null;
    }

    public function setting(string $key): GatewaySetting
    {
        return GatewaySetting::query()->find($key) ?? new GatewaySetting(['key' => $key]);
    }

    /** @return list<string> the currencies of the shop that it can take */
    public function choices(PaymentGateway $gateway): array
    {
        return array_column(array_filter(Currencies::all(), fn (Currency $currency) => in_array($currency, $gateway->currencies(), true)), 'value');
    }

    /** @return array<string, PaymentGateway> what a customer can use for this currency */
    public function usable(Currency $currency): array
    {
        return array_filter($this->all(), function (PaymentGateway $gateway) use ($currency): bool {
            $setting = $this->setting($gateway->key());

            return $setting->is_enabled
                && in_array($currency, $gateway->currencies(), true)
                && in_array($currency->value, $setting->currencies ?? [], true);
        });
    }
}
