<?php

namespace App\Services\Provisioning;

use App\Models\Server;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * One dPanel server's two APIs: the signed provisioning API (/api/whmcs/v1)
 * and the token API (/api/v1). Redirects are not followed, so credentials
 * never go to another host.
 */
class DpanelClient
{
    private const TIMEOUT = 15;

    /** Suspending stops websites, mail and cron one by one. */
    private const CHANGE_TIMEOUT = 45;

    public function __construct(private readonly Server $server) {}

    /** @return array<string, mixed> */
    public function handshake(): array
    {
        return $this->signed('/api/whmcs/v1/handshake');
    }

    /** @return array<string, mixed> */
    public function plans(): array
    {
        return $this->signed('/api/whmcs/v1/plans');
    }

    /** @return array<string, mixed> */
    public function health(): array
    {
        $response = $this->send(fn (PendingRequest $http) => $http->withToken((string) $this->server->api_token)->get($this->url('/api/v1/health')));
        $data = $response->json('data');

        if (! $response->successful() || ! is_array($data)) {
            throw $this->failure($response);
        }

        return $data;
    }

    /**
     * The same external ID again gives the same account, so this can be repeated.
     * It also reopens a suspended account: only call it for a new one.
     *
     * @return array<string, mixed>&array{user_id: int}
     */
    public function provision(string $externalId, string $name, string $email, string $package): array
    {
        $account = $this->account('/api/whmcs/v1/provision', ['external_id' => $externalId, 'name' => $name, 'email' => $email, 'plan_slug' => $package]);
        $userId = $account['user_id'] ?? null;

        return is_int($userId) ? ['user_id' => $userId] + $account : throw new DpanelException('dPanel did not say which account it made.');
    }

    /** @return array<string, mixed> */
    public function changePlan(string $externalId, string $package): array
    {
        return $this->account('/api/whmcs/v1/account/change-plan', ['external_id' => $externalId, 'plan_slug' => $package]);
    }

    /** @return array<string, mixed> */
    public function suspend(string $externalId): array
    {
        return $this->account('/api/whmcs/v1/account/suspend', ['external_id' => $externalId]);
    }

    /** @return array<string, mixed> */
    public function unsuspend(string $externalId): array
    {
        return $this->account('/api/whmcs/v1/account/unsuspend', ['external_id' => $externalId]);
    }

    /** @return array<string, mixed> with `delete_after` */
    public function terminate(string $externalId): array
    {
        return $this->account('/api/whmcs/v1/account/terminate', ['external_id' => $externalId]);
    }

    public function loginUrl(string $externalId): string
    {
        $url = $this->signed('/api/whmcs/v1/sso', ['external_id' => $externalId])['url'] ?? null;

        return is_string($url) ? $url : throw new DpanelException('dPanel gave no login address.');
    }

    /** @return list<array<mixed>> every zone of the server, also those of other customers */
    public function dnsZones(): array
    {
        return $this->list('/api/v1/dns/zones');
    }

    /** @return list<array<mixed>> */
    public function dnsRecords(string $zone): array
    {
        return $this->list($this->recordsPath($zone));
    }

    /**
     * @param  array<string, string|int>  $record
     *
     * @throws ValidationException with dPanel's own messages, as the other two
     */
    public function addDnsRecord(string $zone, array $record): void
    {
        $this->withToken('POST', $this->recordsPath($zone), $record);
    }

    /** @param array<string, string|int> $record */
    public function updateDnsRecord(string $zone, int $id, array $record): void
    {
        $this->withToken('PUT', $this->recordsPath($zone)."/{$id}", $record);
    }

    public function deleteDnsRecord(string $zone, int $id): void
    {
        $this->withToken('DELETE', $this->recordsPath($zone)."/{$id}");
    }

    private function recordsPath(string $zone): string
    {
        return '/api/v1/dns/zones/'.rawurlencode($zone).'/records';
    }

    /** @return list<array<mixed>> */
    private function list(string $path): array
    {
        $response = $this->withToken('GET', $path);
        $data = $response->json('data');

        return is_array($data) ? array_values(array_filter($data, is_array(...))) : throw $this->failure($response);
    }

    /** @param array<string, string|int> $payload */
    private function withToken(string $method, string $path, array $payload = []): Response
    {
        $response = $this->send(fn (PendingRequest $http) => $http->withToken((string) $this->server->api_token)
            ->send($method, $this->url($path), $payload === [] ? [] : ['json' => $payload]));

        $errors = $response->status() === 422 ? $response->json('errors') : null;
        if (is_array($errors) && $errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $response->successful() ? $response : throw $this->failure($response);
    }

    /**
     * @param  array<string, string>  $payload
     * @return array<string, mixed>
     */
    private function account(string $path, array $payload): array
    {
        $account = $this->signed($path, $payload, self::CHANGE_TIMEOUT)['account'] ?? null;

        return is_array($account) ? $account : throw new DpanelException('dPanel gave no account back.');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function signed(string $path, array $payload = [], int $timeout = self::TIMEOUT): array
    {
        $body = json_encode((object) $payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(24));
        $domain = strtolower((string) config('billing.hostname'));
        $canonical = implode("\n", ['POST', $path, $domain, $timestamp, $nonce, hash('sha256', $body)]);

        $response = $this->send(fn (PendingRequest $http) => $http->withHeaders([
            'X-DPanel-Client' => $this->server->client_id,
            'X-WHMCS-Domain' => $domain,
            'X-DPanel-Timestamp' => $timestamp,
            'X-DPanel-Nonce' => $nonce,
            'X-DPanel-Signature' => hash_hmac('sha256', $canonical, $this->server->secret),
        ])->withBody($body, 'application/json')->post($this->url($path)), $timeout);

        $data = $response->json();
        if (! $response->successful() || ! is_array($data) || ($data['ok'] ?? false) !== true) {
            throw $this->failure($response);
        }

        return $data;
    }

    /** @param callable(PendingRequest): Response $request */
    private function send(callable $request, int $timeout = self::TIMEOUT): Response
    {
        try {
            return $request(Http::acceptJson()
                ->connectTimeout(5)
                ->timeout($timeout)
                ->withoutRedirecting()
                ->withOptions(['verify' => $this->server->verify_tls]));
        } catch (ConnectionException $e) {
            throw new DpanelException('No connection: '.$e->getMessage());
        }
    }

    private function failure(Response $response): DpanelException
    {
        $message = $response->json('message');
        // Another application's "not found" also has a message; dPanel's own has `ok` too.
        $fromPanel = is_string($message) && $message !== '' && ($response->status() !== 404 || $response->json('ok') === false);

        return new DpanelException(
            $fromPanel ? $message : "Unexpected answer (HTTP {$response->status()}).",
            $response->status(),
            $fromPanel,
        );
    }

    private function url(string $path): string
    {
        return rtrim($this->server->url, '/').$path;
    }
}
