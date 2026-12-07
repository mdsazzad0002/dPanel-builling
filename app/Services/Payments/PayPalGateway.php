<?php

namespace App\Services\Payments;

use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Models\GatewaySetting;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** PayPal Orders v2. https://developer.paypal.com/docs/api/orders/v2/ */
class PayPalGateway implements OnlineGateway
{
    public function key(): string
    {
        return 'paypal';
    }

    public function name(): string
    {
        return 'PayPal';
    }

    public function currencies(): array
    {
        // Not those that work only inside one country. https://developer.paypal.com/api/rest/reference/currency-codes/
        return [
            Currency::AUD, Currency::CAD, Currency::CHF, Currency::CZK, Currency::DKK, Currency::EUR, Currency::GBP,
            Currency::HKD, Currency::HUF, Currency::ILS, Currency::JPY, Currency::MXN, Currency::NOK, Currency::NZD,
            Currency::PHP, Currency::PLN, Currency::SEK, Currency::SGD, Currency::THB, Currency::TWD, Currency::USD,
        ];
    }

    public function fields(): array
    {
        return [
            ['name' => 'client_id', 'label' => 'Client ID', 'type' => 'text'],
            ['name' => 'client_secret', 'label' => 'Client secret', 'type' => 'secret'],
        ];
    }

    public function start(Payment $payment, GatewaySetting $setting): GatewayCheckout
    {
        $response = $this->send(fn () => $this->api($setting)
            ->withHeaders(['PayPal-Request-Id' => 'create-'.$payment->reference])
            ->post('/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'custom_id' => $payment->reference,
                    'description' => 'Invoice '.$payment->invoice->number,
                    'amount' => ['currency_code' => $payment->currency->value, 'value' => $this->amount($payment)],
                ]],
                'payment_source' => ['paypal' => ['experience_context' => [
                    'shipping_preference' => 'NO_SHIPPING',
                    'user_action' => 'PAY_NOW',
                    'return_url' => route('payments.return', $payment->reference),
                    'cancel_url' => route('payments.return', ['reference' => $payment->reference, 'cancelled' => 1]),
                ]]],
            ]));

        $link = collect((array) $response->json('links'))->first(fn ($link) => in_array($link['rel'] ?? null, ['payer-action', 'approve'], true));
        $url = $link['href'] ?? null;
        $id = $response->json('id');
        if (! $response->successful() || ! is_string($id) || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw $this->failure($response);
        }

        return new GatewayCheckout($url, $id);
    }

    public function check(Payment $payment, GatewaySetting $setting): GatewayResult
    {
        if ($payment->external_id === null) {
            return GatewayResult::pending();
        }
        $path = '/v2/checkout/orders/'.rawurlencode($payment->external_id);
        $api = $this->api($setting);

        $order = $this->send(fn () => $api->get($path));
        if ($order->status() === 404) {
            return GatewayResult::failed('The PayPal checkout has expired.');
        }

        // The customer agreed, but PayPal moves the money only now. Not if the invoice was paid in another way.
        if ($order->successful() && $order->json('status') === 'APPROVED') {
            if ($payment->invoice()->value('status') !== InvoiceStatus::Unpaid) {
                return GatewayResult::pending();
            }
            $order = $this->send(fn () => $api
                ->withHeaders(['PayPal-Request-Id' => 'capture-'.$payment->reference, 'Prefer' => 'return=representation'])
                ->withBody('{}', 'application/json')->post($path.'/capture'));
            $issue = $order->json('details.0.issue');
            if ($issue === 'INSTRUMENT_DECLINED') {
                return GatewayResult::failed('PayPal declined the payment.');
            }
            if ($issue === 'ORDER_ALREADY_CAPTURED') {
                $order = $this->send(fn () => $this->api($setting)->get($path));
            }
        }
        if (! $order->successful()) {
            throw $this->failure($order);
        }

        $capture = $order->json('purchase_units.0.payments.captures.0');
        if (! is_array($capture)) {
            return $order->json('status') === 'VOIDED' ? GatewayResult::failed() : GatewayResult::pending();
        }
        if (($capture['custom_id'] ?? $order->json('purchase_units.0.custom_id')) !== $payment->reference) {
            throw new GatewayException('The PayPal order belongs to another payment.');
        }

        $id = (string) ($capture['id'] ?? '');
        $amount = (string) ($capture['amount']['value'] ?? '');
        $currency = (string) ($capture['amount']['currency_code'] ?? '');

        return match ($capture['status'] ?? null) {
            'COMPLETED' => GatewayResult::paid($id, $amount, $currency),
            'DECLINED', 'FAILED' => GatewayResult::failed('PayPal declined the payment.'),
            'REFUNDED', 'PARTIALLY_REFUNDED' => GatewayResult::review($id, $amount, $currency, 'PayPal has already refunded this payment.'),
            default => GatewayResult::pending($id),
        };
    }

    public function webhookReference(Request $request): ?string
    {
        $id = match ($request->input('event_type')) {
            'CHECKOUT.ORDER.APPROVED' => $request->input('resource.id'),
            'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.DECLINED' => $request->input('resource.custom_id')
                ?? $request->input('resource.supplementary_data.related_ids.order_id'),
            default => null,
        };

        return is_string($id) && $id !== '' ? $id : null;
    }

    /** PayPal refuses "1250.00" for a currency without decimals. */
    private function amount(Payment $payment): string
    {
        return $payment->currency->step() === 100 ? (string) intdiv($payment->amount, 100) : Money::toDecimal($payment->amount);
    }

    private function api(GatewaySetting $setting): PendingRequest
    {
        $base = $setting->is_sandbox ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
        $response = $this->send(fn () => Http::baseUrl($base)->asForm()->acceptJson()->timeout(20)
            ->withBasicAuth($setting->value('client_id'), $setting->value('client_secret'))
            ->post('/v1/oauth2/token', ['grant_type' => 'client_credentials']));
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token)) {
            throw $this->failure($response);
        }

        return Http::baseUrl($base)->acceptJson()->asJson()->timeout(20)->withToken($token);
    }

    /** @param callable(): Response $request */
    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw new GatewayException('No connection to PayPal.');
        }
    }

    private function failure(Response $response): GatewayException
    {
        $reason = $response->json('details.0.issue') ?? $response->json('name') ?? $response->json('error');

        return new GatewayException("PayPal refused the request (HTTP {$response->status()}): ".(is_string($reason) ? $reason : 'no reason given'));
    }
}
