<?php

namespace App\Services\Monitoring;

use App\Enums\ServerStatus;
use App\Models\Server;
use App\Models\ServerCheck;
use App\Notifications\ServerStatusChanged;
use App\Services\Provisioning\DpanelClient;
use App\Services\Provisioning\DpanelException;
use App\Support\StaffAlert;
use Illuminate\Support\Facades\DB;

/** Checks a server, keeps the result, and tells the staff once when its state changes. */
class ServerMonitor
{
    public function __construct(private readonly CertificateInspector $certificates) {}

    public function check(Server $server): ServerCheck
    {
        [$status, $responseMs, $metrics, $problems] = $this->probe($server);

        [$check, $changed] = DB::transaction(function () use ($server, $status, $responseMs, $metrics, $problems): array {
            // Two checks may overlap (schedule and button); count them one at a time.
            $locked = Server::query()->lockForUpdate()->findOrFail($server->id);
            $check = $locked->checks()->create([
                'status' => $status, 'response_ms' => $responseMs, 'metrics' => $metrics, 'problems' => $problems,
            ]);

            return [$check, $this->applyStatus($locked, $status)];
        });

        $server->refresh();
        if ($changed) {
            $this->alert($server, $check);
        }

        return $check;
    }

    /** @return array{ServerStatus, int|null, array<string, mixed>|null, list<string>} */
    private function probe(Server $server): array
    {
        $client = new DpanelClient($server);
        $problems = [];
        $metrics = null;
        $startedAt = hrtime(true);

        try {
            $client->handshake();
        } catch (DpanelException $e) {
            if ($e->isUnreachable()) {
                return [ServerStatus::Down, null, null, [$e->getMessage()]];
            }
            $problems[] = 'Provisioning API: '.$e->getMessage();
        }
        $responseMs = (int) ((hrtime(true) - $startedAt) / 1_000_000);

        if (filled($server->api_token)) {
            try {
                $metrics = $client->health();
                array_push($problems, ...$this->metricProblems($metrics));
            } catch (DpanelException $e) {
                // An older dPanel has no health endpoint; that is not a fault.
                if ($e->status !== 404) {
                    $problems[] = 'Health API: '.$e->getMessage();
                }
            }
        }

        $expiresAt = $this->certificates->expiresAt($server->url);
        if ($expiresAt?->lessThan(now()->addDays((int) config('billing.monitoring.certificate_days')))) {
            $problems[] = $expiresAt->isPast()
                ? 'The TLS certificate expired on '.$expiresAt->toDateString().'.'
                : 'The TLS certificate expires on '.$expiresAt->toDateString().'.';
        }

        return [$problems === [] ? ServerStatus::Up : ServerStatus::Degraded, $responseMs, $metrics, $problems];
    }

    /**
     * @param  array<string, mixed>  $metrics
     * @return list<string>
     */
    private function metricProblems(array $metrics): array
    {
        $problems = [];
        $down = array_keys((array) ($metrics['services'] ?? []), 'down', true);
        if ($down !== []) {
            $problems[] = 'Stopped: '.implode(', ', $down).'.';
        } elseif (($metrics['status'] ?? 'ok') !== 'ok') {
            $problems[] = 'dPanel reports that the server needs attention.';
        }

        foreach ([['Disk', 'disk', 'gb', 'disk_percent'], ['Memory', 'memory', 'mb', 'memory_percent']] as [$label, $key, $unit, $limit]) {
            $total = (float) ($metrics[$key]["total_{$unit}"] ?? 0);
            $percent = $total > 0 ? (int) round((float) ($metrics[$key]["used_{$unit}"] ?? 0) / $total * 100) : 0;
            if ($percent >= (int) config("billing.monitoring.{$limit}")) {
                $problems[] = "{$label} is {$percent}% full.";
            }
        }

        return $problems;
    }

    /** Returns whether the staff should be told. */
    private function applyStatus(Server $server, ServerStatus $seen): bool
    {
        $previous = $server->status;
        $server->last_checked_at = now();

        if ($seen === $previous) {
            $server->pending_status = null;
            $server->pending_count = 0;
            $server->save();

            return false;
        }

        $server->pending_count = $seen === $server->pending_status ? $server->pending_count + 1 : 1;
        $server->pending_status = $seen;

        // The first check has nothing to confirm against.
        $confirmed = $previous === ServerStatus::Unknown
            || $server->pending_count >= (int) config('billing.monitoring.confirm_checks');
        if ($confirmed) {
            $server->status = $seen;
            $server->status_changed_at = now();
            $server->pending_status = null;
            $server->pending_count = 0;
        }
        $server->save();

        return $confirmed && ! ($previous === ServerStatus::Unknown && $seen === ServerStatus::Up);
    }

    private function alert(Server $server, ServerCheck $check): void
    {
        StaffAlert::send(new ServerStatusChanged($server->name, $server->status, $check->problems ?? [], route('admin.servers.show', $server)));
    }
}
