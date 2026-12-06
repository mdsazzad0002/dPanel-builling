<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IpAddress;
use App\Models\Server;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The addresses a Proxmox server gives its virtual servers. */
class IpAddressController extends Controller
{
    /** Most addresses in one go, so a typo in a range cannot add millions. */
    private const MOST = 1024;

    public function store(Request $request, Server $server): RedirectResponse
    {
        abort_unless($server->isProxmox(), 404);
        $data = $request->validate([
            'addresses' => ['required', 'string', 'max:20000'],
            'prefix' => ['required', 'integer', 'min:1', 'max:128'],
            'gateway' => ['required', 'ip'],
        ]);

        $addresses = $this->expand($data['addresses']);
        $isV6 = str_contains($data['gateway'], ':');
        foreach ($addresses as $address) {
            if (str_contains($address, ':') !== $isV6) {
                throw ValidationException::withMessages(['addresses' => __('The addresses and the gateway must all be IPv4, or all IPv6.')]);
            }
        }
        if (! $isV6 && $data['prefix'] > 32) {
            throw ValidationException::withMessages(['prefix' => __('An IPv4 prefix is at most 32.')]);
        }

        $added = DB::transaction(function () use ($server, $addresses, $data): int {
            $known = $server->ipAddresses()->pluck('address')->all();
            $new = array_values(array_diff($addresses, $known));
            foreach ($new as $address) {
                $server->ipAddresses()->create(['address' => $address, 'prefix' => $data['prefix'], 'gateway' => $data['gateway']]);
            }

            return count($new);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count address added.|:count addresses added.', $added)]);

        return to_route('admin.servers.show', $server);
    }

    public function destroy(Server $server, IpAddress $address): RedirectResponse
    {
        abort_unless($address->server_id === $server->id, 404);
        if ($address->service_id !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('A virtual server uses this address, so it cannot be removed.')]);
        } else {
            $address->delete();
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Address removed.')]);
        }

        return to_route('admin.servers.show', $server);
    }

    /**
     * One address or range a line: 203.0.113.10, or 203.0.113.10-203.0.113.20 (IPv4 only).
     *
     * @return list<string>
     */
    private function expand(string $text): array
    {
        $addresses = [];
        foreach (preg_split('/[\s,]+/', trim($text)) ?: [] as $item) {
            [$from, $to] = array_pad(explode('-', $item, 2), 2, null);
            if ($to === null) {
                $addresses[] = filter_var($from, FILTER_VALIDATE_IP) !== false
                    ? (string) inet_ntop((string) inet_pton($from))
                    : throw ValidationException::withMessages(['addresses' => __(':item is not an IP address.', ['item' => $item])]);

                continue;
            }
            $start = filter_var($from, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? ip2long($from) : false;
            $end = filter_var($to, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? ip2long($to) : false;
            if ($start === false || $end === false || $end < $start) {
                throw ValidationException::withMessages(['addresses' => __(':item is not a range of IPv4 addresses.', ['item' => $item])]);
            }
            if ($end - $start + count($addresses) >= self::MOST) {
                throw ValidationException::withMessages(['addresses' => __('Add at most :count addresses at a time.', ['count' => self::MOST])]);
            }
            for ($long = $start; $long <= $end; $long++) {
                $addresses[] = (string) long2ip($long);
            }
        }
        $addresses = array_values(array_unique($addresses));

        return count($addresses) <= self::MOST
            ? $addresses
            : throw ValidationException::withMessages(['addresses' => __('Add at most :count addresses at a time.', ['count' => self::MOST])]);
    }
}
