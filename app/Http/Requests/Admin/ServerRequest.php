<?php

namespace App\Http\Requests\Admin;

use App\Models\Server;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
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

        return [
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'string', 'max:255', 'url:http,https', $this->baseAddress(...), Rule::unique('servers')->ignore($isNew ? null : $server->id)],
            'client_id' => ['required', 'string', 'max:255'],
            // Left empty while editing, the stored one stays.
            'secret' => [$isNew ? 'required' : 'nullable', 'string', 'min:32', 'max:255'],
            'api_token' => ['nullable', 'string', 'starts_with:dp-api-', 'max:255'],
            'verify_tls' => ['boolean'],
            'is_active' => ['boolean'],
            'max_accounts' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    /** @return array<string, mixed> validated input without empty credentials */
    public function serverData(): array
    {
        return array_filter(
            $this->validated(),
            fn (mixed $value, string $key) => ! in_array($key, ['secret', 'api_token'], true) || filled($value),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** Only scheme, host and port; plain http only on this machine, as the API token is sent there. */
    private function baseAddress(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = parse_url((string) $value) ?: [];
        if (array_diff(array_keys($parts), ['scheme', 'host', 'port']) !== []) {
            $fail(__('Enter only the panel address, such as https://panel.example.com:2083.'));
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $isLocal = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost');
        if (($parts['scheme'] ?? '') === 'http' && ! $isLocal) {
            $fail(__('Use https:// so the credentials are not sent in clear text.'));
        }
    }
}
