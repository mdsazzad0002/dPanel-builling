<?php

namespace App\Services\Provisioning;

use App\Models\Server;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * The API of one Proxmox VE node (/api2/json), with an API token. Redirects
 * are not followed, so the token never goes to another host.
 *
 * Slow work (copying a template, starting, deleting) runs as a task on the
 * node; `wait` follows one for a while.
 */
class ProxmoxClient
{
    private const TIMEOUT = 20;

    public function __construct(private readonly Server $server) {}

    /** @return array<string, mixed> */
    public function version(): array
    {
        return $this->data($this->request('GET', '/version'));
    }

    /** @return array<string, mixed> CPU, memory and disk of the node */
    public function nodeStatus(): array
    {
        return $this->data($this->request('GET', "/nodes/{$this->node()}/status"));
    }

    /** A free VM ID in the cluster. */
    public function nextId(): int
    {
        $id = $this->request('GET', '/cluster/nextid')->json('data');

        return is_numeric($id) ? (int) $id : throw new ProxmoxException('Proxmox gave no free VM ID.');
    }

    /**
     * How the VM is now: status (running, stopped), cpu, mem, maxmem, uptime…
     *
     * @return array<string, mixed>|null null when there is no such VM
     */
    public function vm(int $vmid): ?array
    {
        $response = $this->request('GET', $this->vmPath($vmid).'/status/current', allowMissing: true);

        return $response === null ? null : $this->data($response);
    }

    /** @return array<string, mixed> */
    public function config(int $vmid): array
    {
        return $this->data($this->request('GET', $this->vmPath($vmid).'/config'));
    }

    /** A full copy of a template. @return string the task */
    public function cloneTemplate(int $template, int $vmid, string $name): string
    {
        $storage = $this->server->config['storage'] ?? null;

        return $this->task($this->request('POST', "/nodes/{$this->node()}/qemu/{$template}/clone", array_filter([
            'newid' => $vmid,
            'name' => $name,
            'full' => 1,
            'storage' => is_string($storage) && $storage !== '' ? $storage : null,
        ], fn (mixed $value) => $value !== null)));
    }

    /** @param array<string, string|int> $values applied now; some need a restart */
    public function setConfig(int $vmid, array $values): void
    {
        $this->request('PUT', $this->vmPath($vmid).'/config', $values);
    }

    /** Makes a disk bigger; Proxmox cannot make one smaller. */
    public function resizeDisk(int $vmid, string $disk, int $gigabytes): void
    {
        $this->request('PUT', $this->vmPath($vmid).'/resize', ['disk' => $disk, 'size' => "{$gigabytes}G"]);
    }

    /**
     * @param  'start'|'stop'|'shutdown'|'reboot'  $action
     * @return string the task
     */
    public function power(int $vmid, string $action): string
    {
        return $this->task($this->request('POST', $this->vmPath($vmid)."/status/{$action}"));
    }

    /** Deletes the VM with its disks. @return string the task */
    public function destroy(int $vmid): string
    {
        return $this->task($this->request('DELETE', $this->vmPath($vmid).'?purge=1&destroy-unreferenced-disks=1'));
    }

    /**
     * Follows a task until it ends, for at most this long.
     *
     * @return bool false when it is still running
     *
     * @throws ProxmoxException when it ended with an error
     */
    public function wait(string $task, int $seconds): bool
    {
        for ($waited = 0; ; $waited++) {
            $status = $this->data($this->request('GET', "/nodes/{$this->node()}/tasks/".rawurlencode($task).'/status'));
            if (($status['status'] ?? null) === 'stopped') {
                $exit = (string) ($status['exitstatus'] ?? '');

                return $exit === 'OK' || str_starts_with($exit, 'WARNINGS')
                    ? true
                    : throw new ProxmoxException("A Proxmox task failed: {$exit}", 500, true);
            }
            if ($waited >= $seconds) {
                return false;
            }
            Sleep::for(1)->second();
        }
    }

    private function node(): string
    {
        $node = $this->server->config['node'] ?? null;

        return is_string($node) && $node !== '' ? rawurlencode($node) : throw new ProxmoxException('The server has no Proxmox node name.');
    }

    private function vmPath(int $vmid): string
    {
        return "/nodes/{$this->node()}/qemu/{$vmid}";
    }

    /** @return array<string, mixed> */
    private function data(Response $response): array
    {
        $data = $response->json('data');

        return is_array($data) ? $data : throw new ProxmoxException('Proxmox gave an unexpected answer.', $response->status(), true);
    }

    private function task(Response $response): string
    {
        $task = $response->json('data');

        return is_string($task) && str_starts_with($task, 'UPID:') ? $task : throw new ProxmoxException('Proxmox did not start the task.', $response->status(), true);
    }

    /**
     * @param  array<string, string|int>  $form
     * @return ($allowMissing is true ? Response|null : Response)
     */
    private function request(string $method, string $path, array $form = [], bool $allowMissing = false): ?Response
    {
        try {
            $response = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(self::TIMEOUT)
                ->withoutRedirecting()
                ->withOptions(['verify' => $this->server->verify_tls])
                ->withHeaders(['Authorization' => "PVEAPIToken={$this->server->client_id}={$this->server->secret}"])
                ->when($form !== [], fn (PendingRequest $http) => $http->asForm())
                ->send($method, rtrim($this->server->url, '/').'/api2/json'.$path, $form === [] ? [] : ['form_params' => $form]);
        } catch (ConnectionException $e) {
            throw new ProxmoxException('No connection: '.$e->getMessage());
        }

        if ($response->successful()) {
            return $response;
        }

        // Proxmox says it in the status line: "500 Configuration file 'nodes/pve/qemu-server/101.conf' does not exist".
        $reason = trim($response->reason());
        if ($allowMissing && str_contains($reason, 'does not exist')) {
            return null;
        }
        $errors = $response->json('errors');
        $detail = is_array($errors) ? ' '.implode(' ', array_map(fn (mixed $error, string|int $field) => "{$field}: ".(is_string($error) ? trim($error) : ''), $errors, array_keys($errors))) : '';
        // A real Proxmox answer is JSON; a proxy's error page is not.
        $fromPanel = is_array($response->json()) && $reason !== '';

        throw new ProxmoxException(
            $fromPanel ? "Proxmox: {$reason}.{$detail}" : "Unexpected answer (HTTP {$response->status()}).",
            $response->status(),
            $fromPanel,
        );
    }
}
