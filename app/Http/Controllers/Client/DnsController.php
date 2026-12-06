<?php

namespace App\Http\Controllers\Client;

use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\Domains\DnsZones;
use App\Services\Provisioning\DpanelException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The DNS records of a customer's own zones; anyone else's are a 404. */
class DnsController extends Controller
{
    public function __construct(private readonly DnsZones $zones) {}

    public function index(Request $request, int $service): Response|RedirectResponse
    {
        $service = $this->own($request, $service);

        return $this->page($service, function () use ($service): Response|RedirectResponse {
            $zones = $this->zones->all($service);

            return count($zones) === 1
                ? to_route('services.dns.show', [$service, $zones[0]['id']])
                : $this->list($service, null, $zones);
        });
    }

    public function show(Request $request, int $service, string $zone): Response
    {
        $service = $this->own($request, $service);

        return $this->page($service, function () use ($service, $zone): Response {
            $zones = $this->zones->all($service);
            $found = collect($zones)->firstWhere('id', $zone) ?? abort(404);

            return Inertia::render('client/dns/Show', [
                'service' => $service->only(['id', 'plan_name']),
                'zone' => $found,
                'has_other_zones' => count($zones) > 1,
                'records' => $this->zones->records($service, $found),
                'types' => DnsZones::TYPES,
            ]);
        });
    }

    public function store(Request $request, int $service, string $zone): RedirectResponse
    {
        return $this->change($request, $service, $zone, __('Record added.'),
            fn (Service $service, array $found) => $this->zones->add($service, $found, $this->record($request)));
    }

    public function update(Request $request, int $service, string $zone, int $record): RedirectResponse
    {
        return $this->change($request, $service, $zone, __('Record saved.'),
            fn (Service $service, array $found) => $this->zones->update($service, $found, $record, $this->record($request)));
    }

    public function destroy(Request $request, int $service, string $zone, int $record): RedirectResponse
    {
        return $this->change($request, $service, $zone, __('Record deleted.'),
            fn (Service $service, array $found) => $this->zones->delete($service, $found, $record));
    }

    private function own(Request $request, int $service): Service
    {
        return $request->user()->services()->with('server')->findOrFail($service);
    }

    /** Why there is nothing to edit, before dPanel is asked. */
    private function problem(Service $service): ?string
    {
        return match (true) {
            $service->status !== ServiceStatus::Active => 'inactive',
            ! $this->zones->isAvailable($service) => 'unavailable',
            default => null,
        };
    }

    /**
     * @template T of Response|RedirectResponse
     *
     * @param  callable(): T  $page
     * @return T|Response
     */
    private function page(Service $service, callable $page): Response|RedirectResponse
    {
        $problem = $this->problem($service);
        if ($problem !== null) {
            return $this->list($service, $problem);
        }

        try {
            return $page();
        } catch (DpanelException $e) {
            report($e);

            return $this->list($service, 'offline');
        }
    }

    /** @param list<array{id: string, domain: string}> $zones */
    private function list(Service $service, ?string $problem, array $zones = []): Response
    {
        return Inertia::render('client/dns/Index', [
            'service' => $service->only(['id', 'plan_name']),
            'problem' => $problem,
            'zones' => $zones,
        ]);
    }

    /** @param callable(Service, array{id: string, domain: string}): void $change */
    private function change(Request $request, int $service, string $zone, string $done, callable $change): RedirectResponse
    {
        $service = $this->own($request, $service);
        $problem = $this->problem($service);
        if ($problem !== null) {
            throw ValidationException::withMessages(['dns' => $problem === 'inactive'
                ? __('DNS records can be changed only while your hosting is active.')
                : __('DNS records cannot be changed here for this hosting.')]);
        }

        try {
            $change($service, $this->zones->find($service, $zone));
        } catch (DpanelException $e) {
            report($e);
            throw ValidationException::withMessages(['dns' => __('The server could not save this right now. Try again in a minute.')]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $done]);

        return to_route('services.dns.show', [$service, $zone]);
    }

    /** @return array{type: string, name: string, content: string, ttl: int, priority?: int} */
    private function record(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(DnsZones::TYPES)],
            'name' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:2048', 'not_regex:/[\x00-\x1F\x7F]/'],
            'ttl' => ['required', 'integer', 'between:60,86400'],
            'priority' => ['exclude_unless:type,'.implode(',', DnsZones::WITH_PRIORITY), 'required', 'integer', 'between:0,65535'],
        ], [
            'content.not_regex' => __('The value must be one line.'),
        ], [
            'content' => __('value'),
            'ttl' => __('refresh time'),
        ]);

        return [
            'type' => $data['type'],
            'name' => $data['name'],
            'content' => $data['content'],
            'ttl' => (int) $data['ttl'],
            ...isset($data['priority']) ? ['priority' => (int) $data['priority']] : [],
        ];
    }
}
