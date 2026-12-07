<?php

namespace App\Services\Payments;

use App\Enums\Currency;
use App\Models\GatewaySetting;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\Countries;
use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Cards, bKash, Nagad and banks of Bangladesh. https://developer.sslcommerz.com/doc/v4/ */
class SslCommerzGateway implements RefundingGateway
{
    public function key(): string
    {
        return 'sslcommerz';
    }

    public function name(): string
    {
        return 'SSLCommerz (card, bKash, Nagad, bank)';
    }

    public function currencies(): array
    {
        return [Currency::BDT, Currency::USD, Currency::EUR, Currency::INR, Currency::MYR, Currency::SGD];
    }

    public function fields(): array
    {
        return [
            ['name' => 'store_id', 'label' => 'Store ID', 'type' => 'text'],
            ['name' => 'store_password', 'label' => 'Store password', 'type' => 'secret'],
        ];
    }

    public function start(Payment $payment, GatewaySetting $setting): GatewayCheckout
    {
        $client = $payment->invoice->client;
        $text = fn (string $key, int $length) => mb_substr((string) ($client[$key] ?? ''), 0, $length) ?: '-';
        $return = fn (array $query = []) => route('payments.return', ['reference' => $payment->reference, ...$query]);

        $response = $this->send(fn () => Http::asForm()->timeout(20)->post($this->url($setting, '/gwprocess/v4/api.php'), [
            ...$this->credentials($setting),
            'total_amount' => Money::toDecimal($payment->amount),
            'currency' => $payment->currency->value,
            'tran_id' => $payment->reference,
            'success_url' => $return(),
            'fail_url' => $return(),
            'cancel_url' => $return(['cancelled' => 1]),
            'ipn_url' => route('payments.webhook', $this->key()),
            'emi_option' => 0,
            'shipping_method' => 'NO',
            'product_name' => 'Invoice '.$payment->invoice->number,
            'product_category' => 'Hosting',
            'product_profile' => 'non-physical-goods',
            'cus_name' => $text('name', 50),
            'cus_email' => $text('email', 50),
            'cus_phone' => $text('phone', 20),
            'cus_add1' => $text('address', 50),
            'cus_city' => $text('city', 50),
            'cus_postcode' => $text('postcode', 30),
            'cus_country' => mb_substr(Countries::name((string) ($client['country'] ?? '')), 0, 50) ?: '-',
        ]));

        $url = $response->json('GatewayPageURL');
        if ($response->json('status') !== 'SUCCESS' || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new GatewayException('SSLCommerz refused the payment: '.((string) $response->json('failedreason') ?: "HTTP {$response->status()}"));
        }

        return new GatewayCheckout($url, (string) $response->json('sessionkey') ?: null);
    }

    public function check(Payment $payment, GatewaySetting $setting): GatewayResult
    {
        $found = $this->query($setting, 'merchantTransIDvalidationAPI.php', ['tran_id' => $payment->reference]);
        if (($found['APIConnect'] ?? null) !== 'DONE') {
            throw new GatewayException('SSLCommerz did not accept the request: '.json_encode($found['APIConnect'] ?? null));
        }

        $tries = collect((array) ($found['element'] ?? []))->filter(fn ($try) => is_array($try) && ($try['tran_id'] ?? null) === $payment->reference);
        $valid = $tries->first(fn (array $try) => in_array($try['status'] ?? null, ['VALID', 'VALIDATED'], true));
        if ($valid === null) {
            return $tries->isNotEmpty() && $tries->every(fn (array $try) => in_array($try['status'] ?? null, ['FAILED', 'CANCELLED', 'EXPIRED'], true))
                ? GatewayResult::failed()
                : GatewayResult::pending();
        }

        // SSLCommerz wants every payment confirmed with this call.
        $data = $this->query($setting, 'validationserverAPI.php', ['val_id' => (string) ($valid['val_id'] ?? '')]);
        if (! in_array($data['status'] ?? null, ['VALID', 'VALIDATED'], true) || ($data['tran_id'] ?? null) !== $payment->reference) {
            throw new GatewayException('SSLCommerz did not confirm the payment: '.json_encode($data['status'] ?? null));
        }

        $transaction = (string) ($data['bank_tran_id'] ?? '') ?: (string) $data['val_id'];
        // `amount` is in taka; these two are what we asked for.
        [$amount, $currency] = [(string) ($data['currency_amount'] ?? ''), (string) ($data['currency_type'] ?? '')];

        return (string) ($data['risk_level'] ?? '0') === '1'
            ? GatewayResult::review($transaction, $amount, $currency, 'SSLCommerz marks this payment as risky. Check the customer before you approve it.')
            : GatewayResult::paid($transaction, $amount, $currency);
    }

    /** It settles in taka, so for another currency the staff use its own panel. */
    public function canRefund(Payment $payment): bool
    {
        return $payment->transaction_id !== null && $payment->currency === Currency::BDT;
    }

    /** SSLCommerz must have allowed the IP address of this server for refunds. */
    public function refund(Payment $payment, Refund $refund, GatewaySetting $setting): RefundResult
    {
        $data = $this->query($setting, 'merchantTransIDvalidationAPI.php', [
            'bank_tran_id' => (string) $payment->transaction_id,
            'refund_trans_id' => $refund->reference,
            'refund_amount' => Money::toDecimal($refund->amount),
            'refund_remarks' => mb_substr($refund->reason ?? 'Refund of invoice '.$payment->invoice->number, 0, 255),
        ]);
        $text = fn (string $key): string => is_scalar($value = $data[$key] ?? null) ? (string) $value : '';
        if ($text('APIConnect') !== 'DONE') {
            return RefundResult::refused('SSLCommerz did not accept the request: '.($text('APIConnect') ?: 'no reason given').'. Is the IP address of this server allowed there?');
        }
        $id = $text('refund_ref_id');

        return match (strtolower($text('status'))) {
            'success' => RefundResult::done($id),
            'failed' => RefundResult::refused('SSLCommerz refused the refund: '.($text('errorReason') ?: 'no reason given')),
            'processing' => RefundResult::pending($id ?: null, 'SSLCommerz has the refund, but has not finished it yet.'),
            default => throw new GatewayException('SSLCommerz gave an unclear answer about the refund.'),
        };
    }

    public function webhookReference(Request $request): ?string
    {
        return $request->string('tran_id')->toString() ?: null;
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function query(GatewaySetting $setting, string $file, array $query): array
    {
        $response = $this->send(fn () => Http::acceptJson()->timeout(20)
            ->get($this->url($setting, '/validator/api/'.$file), [...$query, ...$this->credentials($setting), 'format' => 'json']));
        $data = $response->json();

        return $response->successful() && is_array($data) ? $data : throw new GatewayException("SSLCommerz gave no usable answer (HTTP {$response->status()}).");
    }

    /** @param callable(): Response $request */
    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            // Its message holds the URL, and so the store password.
            throw new GatewayException('No connection to SSLCommerz.');
        }
    }

    /** @return array{store_id: string, store_passwd: string} */
    private function credentials(GatewaySetting $setting): array
    {
        return ['store_id' => $setting->value('store_id'), 'store_passwd' => $setting->value('store_password')];
    }

    private function url(GatewaySetting $setting, string $path): string
    {
        return ($setting->is_sandbox ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com').$path;
    }
}
