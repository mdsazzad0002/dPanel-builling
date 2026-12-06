<?php

namespace App\Services\Domains;

use App\Models\Server;
use App\Models\Service;
use App\Services\Provisioning\DpanelClient;
use App\Services\Provisioning\DpanelException;
use Illuminate\Validation\ValidationException;

/**
 * The DNS zones of one hosting account. Our token sees every zone of the
 * server, so a zone counts only when dPanel says this account owns it.
 */
class DnsZones
{
    /** What customers can add and change. */
    public const TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SRV', 'CAA'];

    public const WITH_PRIORITY = ['MX', 'SRV'];

    private const FIELDS = ['type', 'name', 'content', 'ttl', 'priority'];

    public function isAvailable(Service $service): bool
    {
        // dPanel only: a virtual server has no DNS zones here.
        return $service->server instanceof Server && ! $service->server->isProxmox() && (string) $service->server->api_token !== '';
    }

    /** @return list<array{id: string, domain: string}> */
    public function all(Service $service): array
    {
        $owner = $service->panel_user_id;
        // Zones without an owner also have null here.
        if ($owner === null) {
            return [];
        }

        $zones = [];
        foreach ($this->client($service)->dnsZones() as $zone) {
            $id = $zone['id'] ?? null;
            $domain = $zone['domain'] ?? null;
            if (($zone['owner_id'] ?? null) === $owner && is_string($id) && $id !== '' && is_string($domain)) {
                $zones[] = ['id' => $id, 'domain' => strtolower($domain)];
            }
        }

        return $zones;
    }

    /** @return array{id: string, domain: string} or a 404 */
    public function find(Service $service, string $id): array
    {
        foreach ($this->all($service) as $zone) {
            if ($zone['id'] === $id) {
                return $zone;
            }
        }

        abort(404);
    }

    /**
     * @param  array{id: string, domain: string}  $zone  from find()
     * @return list<array{id: int, name: string, type: string, content: string, ttl: int, priority: int|null, disabled: bool, locked: string|null}>
     */
    public function records(Service $service, array $zone): array
    {
        $records = [];
        foreach ($this->client($service)->dnsRecords($zone['id']) as $row) {
            if (! is_int($row['id'] ?? null) || ! is_string($row['name'] ?? null) || ! is_string($row['type'] ?? null)) {
                throw new DpanelException('dPanel gave a DNS record that cannot be read.');
            }
            $content = is_string($row['content'] ?? null) ? $row['content'] : '';
            $records[] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'type' => $row['type'],
                'content' => $row['type'] === 'TXT' ? $this->plainText($content) : $content,
                'ttl' => (int) ($row['ttl'] ?? 0),
                'priority' => is_int($row['priority'] ?? null) ? $row['priority'] : null,
                'disabled' => ($row['status'] ?? null) === 'disabled',
                'locked' => $this->lockReason($zone['domain'], $row['type'], $row['name']),
            ];
        }

        return $records;
    }

    /**
     * @param  array{id: string, domain: string}  $zone  from find()
     * @param  array{type: string, name: string, content: string, ttl: int, priority?: int}  $record
     */
    public function add(Service $service, array $zone, array $record): void
    {
        $this->refuseLocked($zone, $record);
        $this->change(fn () => $this->client($service)->addDnsRecord($zone['id'], $record));
    }

    /**
     * @param  array{id: string, domain: string}  $zone  from find()
     * @param  array{type: string, name: string, content: string, ttl: int, priority?: int}  $record
     */
    public function update(Service $service, array $zone, int $id, array $record): void
    {
        $this->editable($service, $zone, $id);
        $this->refuseLocked($zone, $record);
        $this->change(fn () => $this->client($service)->updateDnsRecord($zone['id'], $id, $record));
    }

    /** @param array{id: string, domain: string} $zone from find() */
    public function delete(Service $service, array $zone, int $id): void
    {
        $this->editable($service, $zone, $id);
        $this->change(fn () => $this->client($service)->deleteDnsRecord($zone['id'], $id));
    }

    /** @param array{id: string, domain: string} $zone */
    private function editable(Service $service, array $zone, int $id): void
    {
        foreach ($this->records($service, $zone) as $record) {
            if ($record['id'] === $id) {
                if ($record['locked'] !== null) {
                    throw ValidationException::withMessages(['dns' => $record['locked']]);
                }

                return;
            }
        }

        abort(404);
    }

    /**
     * @param  array{id: string, domain: string}  $zone
     * @param  array{type: string, name: string, content: string, ttl: int, priority?: int}  $record
     */
    private function refuseLocked(array $zone, array $record): void
    {
        $reason = $this->lockReason($zone['domain'], $record['type'], $record['name']);
        if ($reason !== null) {
            throw ValidationException::withMessages(['name' => $reason]);
        }
    }

    private function lockReason(string $domain, string $type, string $name): ?string
    {
        $name = rtrim(strtolower(trim($name)), '.');

        return match (true) {
            $type === 'SOA' => 'The server keeps this record up to date by itself.',
            $type === 'NS' && in_array($name, ['', '@', $domain], true) => 'The nameservers of the domain itself are set by us.',
            ! in_array($type, self::TYPES, true) => 'This type of record cannot be changed here.',
            default => null,
        };
    }

    /** Errors of fields that our form does not have go to `dns`. */
    private function change(callable $change): void
    {
        try {
            $change();
        } catch (ValidationException $e) {
            $errors = [];
            foreach ($e->errors() as $field => $messages) {
                $field = in_array($field, self::FIELDS, true) ? $field : 'dns';
                $errors[$field] = [...$errors[$field] ?? [], ...$messages];
            }
            throw ValidationException::withMessages($errors);
        } catch (DpanelException $e) {
            throw $e->status === 422 && $e->fromPanel ? ValidationException::withMessages(['dns' => $e->getMessage()]) : $e;
        }
    }

    /**
     * Quoted strings of at most 255 characters, as one text. dPanel quotes it
     * again, so a value that would not survive that stays as it is.
     */
    private function plainText(string $content): string
    {
        if (preg_match('/^(?:"(?:[^"\\\\]|\\\\["\\\\])*+"\s*)+$/D', $content) !== 1) {
            return $content;
        }
        preg_match_all('/"((?:[^"\\\\]|\\\\.)*+)"/', $content, $strings);
        $text = (string) preg_replace('/\\\\(.)/', '$1', implode('', $strings[1]));

        return $text === '' || $text !== trim($text) || str_starts_with($text, '"') ? $content : $text;
    }

    private function client(Service $service): DpanelClient
    {
        return $service->server instanceof Server ? new DpanelClient($service->server) : throw new DpanelException('The service has no server.');
    }
}
