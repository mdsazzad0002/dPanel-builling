<?php

namespace App\Services\Provisioning;

use App\Models\Server;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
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

    /** One part of 5 MB; two of these fit in the time of one job. */
    private const CHUNK_TIMEOUT = 30;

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

    /**
     * Makes our package or changes it, also for the accounts that have it.
     *
     * @param  array<string, int|bool>  $limits
     * @param  array{role: string, permissions: list<string>}|null  $access
     */
    public function savePlan(string $slug, string $name, array $limits, ?array $access = null): void
    {
        try {
            $this->signed('/api/whmcs/v1/plans/save', [
                'slug' => $slug,
                'name' => mb_substr($name, 0, 64),
                ...Arr::mapWithKeys(Arr::except($limits, ['enforce_storage', 'block_bandwidth']), fn (int|bool $value, string $name) => ["max_{$name}" => (int) $value]),
                'enforcement_mode' => $limits['enforce_storage'] ? 'enforce' : 'report',
                'over_bandwidth_action' => $limits['block_bandwidth'] ? 'block' : 'notify',
                ...($access ?? []),
            ], self::CHANGE_TIMEOUT);
        } catch (DpanelException $e) {
            throw $e->status === 404 ? new DpanelException(__('This dPanel is too old to take limits from here. Update it, or sell a package that was made on it.'), 404, true) : $e;
        }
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
     * @return array{user_id: int, email: string|null, delete_after: string|null}
     */
    public function provision(string $externalId, string $name, string $email, string $package): array
    {
        $account = $this->account('/api/whmcs/v1/provision', ['external_id' => $externalId, 'name' => $name, 'email' => $email, 'plan_slug' => $package]);
        $userId = $account['user_id'] ?? null;

        if (! is_int($userId)) {
            throw new DpanelException('dPanel did not say which account it made.');
        }
        $text = fn (string $key): ?string => is_string($value = $account[$key] ?? null) ? $value : null;

        return ['user_id' => $userId, 'email' => $text('email'), 'delete_after' => $text('delete_after')];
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

    /** @return array<string, mixed> `accounts`, `websites` and `plans`, also those made on the panel */
    public function inventory(): array
    {
        try {
            return $this->signed('/api/whmcs/v1/inventory', timeout: self::CHANGE_TIMEOUT);
        } catch (DpanelException $e) {
            throw $e->status === 404 ? new DpanelException(__('This dPanel is too old to be synced. Update it first.'), 404, true) : $e;
        }
    }

    /**
     * What accounts use of their package, by external ID. An older dPanel does not know this.
     *
     * @param  list<string>|null  $externalIds  null for every account of ours
     * @return array<string, array{resources: list<array<string, mixed>>, sampled_at: string|null}>
     */
    public function usage(?array $externalIds = null): array
    {
        $accounts = $this->signed('/api/whmcs/v1/usage', $externalIds === null ? [] : ['external_ids' => $externalIds])['accounts'] ?? null;
        $usage = [];
        foreach (is_array($accounts) ? $accounts : [] as $account) {
            if (is_array($account) && is_string($account['external_id'] ?? null) && is_array($account['resources'] ?? null)) {
                $usage[$account['external_id']] = [
                    'resources' => array_values(array_filter($account['resources'], is_array(...))),
                    'sampled_at' => is_string($account['sampled_at'] ?? null) ? $account['sampled_at'] : null,
                ];
            }
        }

        return $usage;
    }

    /** Takes over an account that exists. Its password and websites stay. Can be repeated. */
    public function adopt(int $userId, string $email, string $externalId, string $package): bool
    {
        $account = $this->signed('/api/whmcs/v1/account/adopt', ['user_id' => $userId, 'email' => $email, 'external_id' => $externalId, 'plan_slug' => $package], self::CHANGE_TIMEOUT)['account'] ?? null;

        return is_array($account) && ($account['suspended'] ?? false) === true;
    }

    /** Closes an account that no service here is for. dPanel keeps its data for 30 days. */
    public function closeAccount(int $userId, string $email, ?string $externalId): void
    {
        $this->signed('/api/whmcs/v1/account/close', ['user_id' => $userId, 'email' => $email, 'external_id' => $externalId], self::CHANGE_TIMEOUT);
    }

    public function giveWebsite(string $id, string $domain, int $userId): void
    {
        $this->signed('/api/whmcs/v1/website/owner', ['website_id' => $id, 'domain' => $domain, 'user_id' => $userId], self::CHANGE_TIMEOUT);
    }

    /** To the trash of the panel, in the background. */
    public function removeWebsite(string $id, string $domain): void
    {
        $this->signed('/api/whmcs/v1/website/remove', ['website_id' => $id, 'domain' => $domain], self::CHANGE_TIMEOUT);
    }

    public function deletePlan(string $slug): void
    {
        $this->signed('/api/whmcs/v1/plans/delete', ['slug' => $slug]);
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

    /** @return array<string, mixed> `user` and `token` of our API token */
    public function me(): array
    {
        return $this->data('GET', '/api/v1/me');
    }

    /** @return list<array<mixed>> every website of the server, with `owner_id` */
    public function websites(): array
    {
        return $this->list('/api/v1/websites');
    }

    /** @return array<string, mixed> */
    public function migrationHandshake(): array
    {
        return $this->data('GET', '/api/v1/migration/handshake');
    }

    /** @return array{websites: list<array<mixed>>, dns_zones: list<array<mixed>>} all of the server, with what can be copied; an older dPanel gives no zones */
    public function migrationInventory(): array
    {
        $inventory = $this->data('GET', '/api/v1/migration/inventory', [], self::CHANGE_TIMEOUT);
        $rows = fn (mixed $list): array => is_array($list) ? array_values(array_filter($list, is_array(...))) : throw new DpanelException('dPanel gave no list of websites.');

        return ['websites' => $rows($inventory['websites'] ?? null), 'dns_zones' => $rows($inventory['dns_zones'] ?? [])];
    }

    /**
     * @param  'website'|'dns'|'mail'  $kind
     * @return array<string, mixed> with `id`; dPanel packs it in the background
     */
    public function startExport(string $kind, string $domain): array
    {
        return $this->data('POST', '/api/v1/migration/exports', ['kind' => $kind, 'domain' => $domain]);
    }

    /** @return array<string, mixed> with `status`, and when it is ready `size`, `total` and `sha256` */
    public function export(string $id): array
    {
        return $this->data('GET', '/api/v1/migration/exports/'.rawurlencode($id));
    }

    public function exportChunk(string $id, int $index): string
    {
        $response = $this->send(fn (PendingRequest $http) => $http->withToken((string) $this->server->api_token)
            ->get($this->url('/api/v1/migration/exports/'.rawurlencode($id)."/chunks/{$index}")), self::CHUNK_TIMEOUT);
        if (! $response->successful()) {
            throw $this->failure($response);
        }
        $bytes = $response->body();

        return hash_equals(hash('sha256', $bytes), $response->header('X-Chunk-Sha256')) ? $bytes : throw new DpanelException('A part of the copy was damaged on its way.');
    }

    public function deleteExport(string $id): void
    {
        $this->withToken('DELETE', '/api/v1/migration/exports/'.rawurlencode($id));
    }

    /**
     * @param  array<string, mixed>  $package
     * @return array<string, mixed> with `id`
     */
    public function startUpload(array $package): array
    {
        return $this->data('POST', '/api/v1/migration/uploads', $package);
    }

    /** Sending the same part again replaces it. */
    public function uploadChunk(string $id, int $index, string $bytes): void
    {
        $response = $this->send(fn (PendingRequest $http) => $http->withToken((string) $this->server->api_token)
            ->attach('chunk', $bytes, "chunk-{$index}.part")
            ->post($this->url('/api/v1/migration/uploads/'.rawurlencode($id)."/chunks/{$index}"), ['sha256' => hash('sha256', $bytes)]), self::CHUNK_TIMEOUT);
        if (! $response->successful()) {
            throw $this->failure($response);
        }
    }

    /** Puts the parts together and imports them in the background. Can be repeated. */
    public function completeUpload(string $id): void
    {
        $this->withToken('POST', '/api/v1/migration/uploads/'.rawurlencode($id).'/complete', [], self::CHANGE_TIMEOUT);
    }

    /** @return array<string, mixed> with `status` */
    public function upload(string $id): array
    {
        return $this->data('GET', '/api/v1/migration/uploads/'.rawurlencode($id));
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

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function data(string $method, string $path, array $payload = [], int $timeout = self::TIMEOUT): array
    {
        $response = $this->withToken($method, $path, $payload, $timeout);
        $data = $response->json('data');

        return is_array($data) ? $data : throw $this->failure($response);
    }

    /** @param array<string, mixed> $payload */
    private function withToken(string $method, string $path, array $payload = [], int $timeout = self::TIMEOUT): Response
    {
        $response = $this->send(fn (PendingRequest $http) => $http->withToken((string) $this->server->api_token)
            ->send($method, $this->url($path), $payload === [] ? [] : ['json' => $payload]), $timeout);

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
