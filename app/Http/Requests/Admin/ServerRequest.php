<?php

namespace App\Http\Requests\Admin;

use App\Enums\ServerType;
use App\Models\Server;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ServerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $server = $this->route('server');
        $this->merge([
            // The type is chosen once: services depend on it.
            'type' => $server instanceof Server ? $server->type->value : ($this->input('type') ?: ServerType::Dpanel->value),
            'templates' => is_string($this->input('templates')) ? $this->templateLines($this->input('templates')) : $this->input('templates'),
            'url' => is_string($this->input('url')) ? rtrim(trim($this->input('url')), '/') : $this->input('url'),
            'verify_tls' => $this->boolean('verify_tls'),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $server = $this->route('server');
        $isNew = ! $server instanceof Server;

        $isProxmox = $this->input('type') === ServerType::Proxmox->value;

        return [
            'type' => ['required', Rule::enum(ServerType::class)],
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'string', 'max:255', 'url:http,https', $this->baseAddress(...), Rule::unique('servers')->ignore($isNew ? null : $server->id)],
            // Proxmox: the API token ID, such as billing@pve!vps.
            'client_id' => ['required', 'string', 'max:255', ...($isProxmox ? ['regex:/^[^@\s!=]+@[^@\s!=]+![A-Za-z0-9._-]+$/'] : [])],
            // Left empty while editing, the stored one stays. Proxmox token values are UUIDs.
            'secret' => [$isNew ? 'required' : 'nullable', 'string', $isProxmox ? 'uuid' : 'min:32', 'max:255'],
            'api_token' => $isProxmox ? ['prohibited'] : ['nullable', 'string', 'starts_with:dp-api-', 'max:255'],
            'verify_tls' => ['boolean'],
            'is_active' => ['boolean'],
            'max_accounts' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            ...($isProxmox ? [
                'node' => ['required', 'string', 'max:63', 'regex:/^[A-Za-z0-9][A-Za-z0-9.-]*$/'],
                'storage' => ['nullable', 'string', 'max:63', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
                'disk' => ['nullable', 'string', 'regex:/^(scsi|virtio|sata|ide)\d{1,2}$/'],
                'nameservers' => ['nullable', 'string', 'max:255', $this->nameservers(...)],
                'templates' => ['required', 'array', 'min:1', 'max:30'],
                'templates.*.name' => ['required', 'string', 'max:50'],
                'templates.*.vmid' => ['required', 'integer', 'min:100', 'max:999999999', 'distinct'],
                'templates.*.key' => ['required', 'string', 'distinct'],
            ] : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'client_id.regex' => __('Enter the token ID as user@realm!name, such as billing@pve!vps.'),
            'secret.uuid' => __('Enter the secret of the API token: it looks like 8a1f…-…-….'),
            'templates.required' => __('Add at least one template, one a line: Ubuntu 24.04 = 9000.'),
            'templates.*.vmid' => __('Each template line needs a VM ID of 100 or more: Ubuntu 24.04 = 9000.'),
            'templates.*.key.distinct' => __('Two templates have the same name.'),
        ];
    }

    /**
     * "Ubuntu 24.04 = 9000" a line. A VM ID that is not a number stays a string, for the rules.
     *
     * @return list<array{key: string, name: string, vmid: int|string}>
     */
    private function templateLines(string $text): array
    {
        $templates = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            [$name, $vmid] = array_map(trim(...), explode('=', $line, 2) + [1 => '']);
            $templates[] = ['key' => Str::slug($name), 'name' => $name, 'vmid' => ctype_digit($vmid) ? (int) $vmid : $vmid];
        }

        return $templates;
    }

    private function nameservers(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (preg_split('/[\s,]+/', trim((string) $value)) ?: [] as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP) === false) {
                $fail(__('Enter DNS servers as IP addresses, such as 1.1.1.1 8.8.8.8.'));

                return;
            }
        }
    }

    /** @return array<string, mixed> validated input without empty credentials */
    public function serverData(): array
    {
        $data = $this->validated();
        if ($data['type'] === ServerType::Proxmox->value) {
            $data['config'] = [
                'node' => $data['node'],
                'storage' => $data['storage'] ?? null,
                'disk' => $data['disk'] ?? null,
                'nameservers' => isset($data['nameservers']) ? implode(' ', preg_split('/[\s,]+/', trim($data['nameservers'])) ?: []) : null,
                'templates' => array_map(fn (array $template) => ['key' => (string) $template['key'], 'name' => (string) $template['name'], 'vmid' => (int) $template['vmid']], array_values($data['templates'])),
            ];
        }
        unset($data['node'], $data['storage'], $data['disk'], $data['nameservers'], $data['templates']);

        return array_filter(
            $data,
            fn (mixed $value, string $key) => ! in_array($key, ['secret', 'api_token'], true) || filled($value),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** Only scheme, host and port; plain http only on this machine, as the API token is sent there. */
    private function baseAddress(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = parse_url((string) $value) ?: [];
        if (array_diff(array_keys($parts), ['scheme', 'host', 'port']) !== []) {
            $fail(__('Enter only the panel address, such as https://panel.example.com:2083 or https://pve.example.com:8006.'));
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $isLocal = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost');
        if (($parts['scheme'] ?? '') === 'http' && ! $isLocal) {
            $fail(__('Use https:// so the credentials are not sent in clear text.'));
        }
    }
}
