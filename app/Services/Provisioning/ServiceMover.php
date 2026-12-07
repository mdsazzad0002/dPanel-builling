<?php

namespace App\Services\Provisioning;

use App\Enums\OrderItemKind;
use App\Enums\ServerStatus;
use App\Enums\ServiceStatus;
use App\Enums\TransferStatus;
use App\Jobs\RunServiceTransfer;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\User;
use App\Notifications\ServiceChanged;
use App\Services\Billing\BillingException;
use App\Services\Billing\ServerPicker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Moves a hosting account to another dPanel server: an account there, then a
 * copy of every website with its database, of its DNS records and of its mail,
 * and once the staff have looked at it the service changes servers and the old
 * account is closed.
 *
 * Both accounts have the same external ID, each on its own server. So a move
 * that is tried again, or goes back, finds the account it made before.
 *
 * @phpstan-import-type Site from ServiceTransfer
 */
class ServiceMover
{
    /** A run starts no new part after this; with a slow last one it stays within the job's time. */
    private const RUN_SECONDS = 15;

    private const POLL_SECONDS = 10;

    /** Packing or importing a large website can wait its turn and then take an hour. */
    private const WAIT_HOURS = 4;

    /** Checking an upload can take longer than we wait for the answer. */
    private const COMPLETE_SECONDS = 900;

    private const FINISHED = ['done', 'skipped'];

    /** In this order: mail needs its website there, and puts its key in the DNS records. */
    private const KINDS = ['website', 'dns', 'mail'];

    public function __construct(private readonly ServiceManager $services, private readonly ServerPicker $picker) {}

    /** @return Collection<int, Server> servers that can take this package; empty for a virtual server */
    public function targets(Server $from, ?string $package = null): Collection
    {
        if ($from->isProxmox()) {
            return new Collection;
        }

        return Server::query()->where('type', $from->type)->whereKeyNot($from->id)->where('is_active', true)->where('status', '!=', ServerStatus::Down)
            ->when($package !== null, fn (Builder $query) => $query->whereHas('packages', fn (Builder $query) => $query->where('slug', $package)))
            ->orderBy('name')->get();
    }

    /** Asks both servers whether our tokens may copy between them. */
    public function check(Server $from, Server $to): void
    {
        if ($from->is($to) || $from->isProxmox() || $to->isProxmox()) {
            throw new BillingException(__('Hosting can only be moved from one dPanel server to another.'));
        }
        $chunks = [];
        foreach (['migration:read' => $from, 'migration:write' => $to] as $scope => $server) {
            if (blank($server->api_token)) {
                throw new BillingException(__(':server has no API token. Add one with the scopes websites:read and :scope.', ['server' => $server->name, 'scope' => $scope]));
            }
            $client = new DpanelClient($server);
            $me = $client->me();
            foreach (['websites:read', $scope] as $needed) {
                if (! in_array($needed, (array) ($me['token']['usable_scopes'] ?? []), true)) {
                    throw new BillingException(__('The API token of :server needs the scope :scope.', ['server' => $server->name, 'scope' => $needed]));
                }
            }
            // Another user sees only some websites, and the rest would silently stay behind.
            if (($me['user']['role'] ?? null) !== 'admin') {
                throw new BillingException(__('The API token of :server must belong to a dPanel administrator.', ['server' => $server->name]));
            }
            $chunks[] = $client->migrationHandshake()['chunk_size'] ?? null;
        }
        if ($chunks[0] === null || $chunks[0] !== $chunks[1]) {
            throw new BillingException(__('These servers have dPanel versions that cannot copy to each other. Update dPanel first.'));
        }
    }

    /** Call check() first: once for all the hosting that moves between two servers. */
    public function start(Service $service, Server $to, User $staff): ServiceTransfer
    {
        $transfer = $this->services->exclusively($service, fn (Service $service) => DB::transaction(function () use ($service, $to, $staff): ServiceTransfer {
            // The same order of locks as a new order, which also takes a place on a server.
            User::query()->lockForUpdate()->findOrFail($service->user_id);
            $to = Server::query()->lockForUpdate()->findOrFail($to->id);
            $this->mustBeMovable($service);
            if ($service->transfers()->tap(ServiceTransfer::open(...))->exists()) {
                throw new BillingException(__('This hosting is already being moved.'));
            }
            if ($service->transfers()->tap(ServiceTransfer::withAccountToClose(...))->exists()) {
                throw new BillingException(__('The unused account of the last move is not closed yet. Close it first.'));
            }
            $from = $service->server ?? throw new BillingException(__('The server of this service was removed.'));
            if (! $this->targets($from, $service->package_slug)->contains($to)) {
                throw new BillingException(__(':server cannot take this hosting: it is not active, or it does not have the package :package.', ['server' => $to->name, 'package' => $service->package_slug]));
            }
            if ($this->picker->serversOf($service->user, $service)->contains($to->id)) {
                throw new BillingException(__('The customer already has an account on :server.', ['server' => $to->name]));
            }
            // An account it left there before is used again.
            $service->transfers()->where('extra_server_id', $to->id)->update(['extra_server_id' => null]);
            if (! $this->picker->hasRoom($to)) {
                throw new BillingException(__(':server is full.', ['server' => $to->name]));
            }

            $transfer = $service->transfers()->create([
                'user_id' => $service->user_id, 'from_server_id' => $from->id, 'to_server_id' => $to->id, 'extra_server_id' => $to->id,
                'started_by' => $staff->id, 'status' => TransferStatus::Running, 'package_slug' => $service->package_slug,
            ]);
            $service->events()->create(['user_id' => $staff->id, 'action' => 'move_started', 'note' => "{$from->name} to {$to->name}"]);

            return $transfer;
        }));
        RunServiceTransfer::dispatch($transfer);

        return $transfer;
    }

    /**
     * After a failure it goes on with what is left; after a finished copy it
     * copies all again. Only the mail then: that adds what came in since, and
     * leaves websites alone that may be in use on the new server already.
     */
    public function runAgain(ServiceTransfer $transfer, bool $onlyMail = false): void
    {
        $this->services->exclusively($transfer->service, function (Service $service) use ($transfer, $onlyMail): void {
            $this->mustHaveStatus($transfer, ...($onlyMail ? [TransferStatus::Review] : [TransferStatus::Failed, TransferStatus::Review]));
            $this->mustBeMovable($service);
            $isFinished = fn (array $site): bool => $onlyMail ? $site['status'] === 'skipped' || ($site['kind'] ?? 'website') !== 'mail' : in_array($site['status'], self::FINISHED, true);
            $sites = ($transfer->status === TransferStatus::Review && ! $onlyMail) || $transfer->sites === null ? null
                : array_map(fn (array $site) => $isFinished($site) ? $site : $this->unstarted($site), $transfer->sites);
            $transfer->update(['status' => TransferStatus::Running, 'error' => null, 'sites' => $sites]);
        });
        RunServiceTransfer::dispatch($transfer);
    }

    /** The service uses the new server from now on. */
    public function confirm(ServiceTransfer $transfer, User $staff): void
    {
        $this->services->exclusively($transfer->service, function (Service $service) use ($transfer, $staff): void {
            $this->mustHaveStatus($transfer, TransferStatus::Review);
            $this->mustBeMovable($service);
            $to = $transfer->toServer ?? throw new BillingException(__('The new server was removed.'));
            if ($service->package_slug !== $transfer->package_slug) {
                // The plan was changed while the websites were copied.
                $to->provisioner()->changePackage($service, $service->package_slug);
            }
            DB::transaction(function () use ($service, $transfer, $to, $staff): void {
                $service->update(['server_id' => $to->id, 'panel_user_id' => $transfer->panel_user_id]);
                // This is what holds the place on a server.
                $service->orderItems()->where('kind', OrderItemKind::New)->update(['server_id' => $to->id]);
                $transfer->update(['status' => TransferStatus::Completed, 'extra_server_id' => $transfer->from_server_id, 'finished_at' => now()]);
                $service->events()->create(['user_id' => $staff->id, 'action' => 'moved', 'note' => "{$transfer->fromServer?->name} to {$to->name}"]);
            });
            $service->load('server')->user->notify(new ServiceChanged($service, 'moved'));
        });
    }

    /** The service stays where it is. */
    public function cancel(ServiceTransfer $transfer, User $staff): void
    {
        $this->services->exclusively($transfer->service, function (Service $service) use ($transfer, $staff): void {
            $this->mustHaveStatus($transfer, ...TransferStatus::open());
            DB::transaction(function () use ($service, $transfer, $staff): void {
                $transfer->update(['status' => TransferStatus::Cancelled, 'error' => null, 'finished_at' => now()]);
                $service->events()->create(['user_id' => $staff->id, 'action' => 'move_cancelled', 'note' => "Stays on {$transfer->fromServer?->name}"]);
            });
        });
    }

    /**
     * Closes the account that is not used any more: the old one after confirm(),
     * the new one after cancel(). Doing it twice changes nothing.
     */
    public function closeUnused(ServiceTransfer $transfer): void
    {
        $this->services->exclusively($transfer->service, function (Service $service) use ($transfer): void {
            $server = $transfer->refresh()->extraServer;
            if (! $transfer->hasAccountToClose() || $server === null) {
                return;
            }
            if ($service->server_id === $server->id) {
                throw new BillingException(__('The service uses this account, so it is not closed.'));
            }
            try {
                $deleteAfter = $server->provisioner()->terminate($service);
            } catch (ProvisioningException $e) {
                $transfer->update(['error' => mb_substr($e->getMessage(), 0, 500)]);
                throw $e;
            }
            $transfer->update(['error' => null, 'delete_after' => $deleteAfter, 'extra_server_id' => $deleteAfter === null ? null : $server->id]);
            $service->events()->create(['action' => 'unused_closed', 'note' => "On {$server->name}"]);
        });
    }

    /** @return bool false when it was not running any more */
    public function failed(ServiceTransfer $transfer, string $problem): bool
    {
        return ServiceTransfer::query()->whereKey($transfer->id)->where('status', TransferStatus::Running)
            ->update(['status' => TransferStatus::Failed, 'error' => mb_substr($problem, 0, 500)]) === 1;
    }

    /**
     * Does the next short piece of the work. Where it is, is saved after each
     * step, so a run that was cut off goes on from there.
     *
     * @return int|null seconds to wait before the next piece, null when there is none
     */
    public function advance(ServiceTransfer $transfer): ?int
    {
        if ($transfer->refresh()->status !== TransferStatus::Running) {
            return null;
        }
        $transfer->touch();
        try {
            return $this->step($transfer);
        } catch (\Throwable $e) {
            // Cancelled in the meantime: then it does not matter what went wrong.
            if ($transfer->refresh()->status !== TransferStatus::Running) {
                return null;
            }
            throw $e;
        }
    }

    private function step(ServiceTransfer $transfer): ?int
    {
        $service = $transfer->service;
        // dPanel stops the websites of a suspended account, so they cannot be copied.
        if ($service->status !== ServiceStatus::Active) {
            throw new BillingException(__('This is not possible: the service is :status.', ['status' => $service->status->value]));
        }
        if ($transfer->panel_user_id === null) {
            $this->makeAccount($transfer);

            return 0;
        }
        if ($transfer->sites === null) {
            $this->findSites($transfer, $service);

            return 0;
        }
        foreach ($transfer->sites as $index => $site) {
            if (! in_array($site['status'], self::FINISHED, true)) {
                return $this->copy($transfer, $index, $site);
            }
        }
        $this->mustHaveArrived($transfer);
        $this->save($transfer, ['status' => TransferStatus::Review]);
        $service->events()->create(['action' => 'move_copied', 'note' => 'Waits to be checked and confirmed.']);

        return null;
    }

    private function makeAccount(ServiceTransfer $transfer): void
    {
        $this->services->exclusively($transfer->service, function (Service $service) use ($transfer): void {
            $this->mustHaveStatus($transfer, TransferStatus::Running);
            $client = $this->to($transfer);
            $account = $client->provision($service->external_id, $service->user->name, $service->user->email, $transfer->package_slug);
            if ($account['delete_after'] !== null) {
                // It left this account here before. An older dPanel would still delete it.
                $client->unsuspend($service->external_id);
            }
            $this->save($transfer, ['panel_user_id' => $account['user_id'], 'panel_email' => $account['email'] ?? $service->user->email]);
        });
    }

    private function findSites(ServiceTransfer $transfer, Service $service): void
    {
        $owner = $service->panel_user_id ?? throw new BillingException(__('It is not known which dPanel user this hosting has, so its websites cannot be found.'));
        $source = $this->from($transfer);
        $inventory = $source->migrationInventory();
        $details = array_column($inventory['websites'], null, 'domain');
        $kinds = array_intersect((array) ($source->migrationHandshake()['kinds'] ?? []), (array) ($this->to($transfer)->migrationHandshake()['kinds'] ?? []));
        $there = array_column($this->to($transfer)->websites(), 'owner_id', 'domain');

        $sites = [];
        foreach ($source->websites() as $website) {
            if (($website['owner_id'] ?? null) !== $owner) {
                continue;
            }
            $domain = (string) ($website['domain'] ?? '');
            // The import replaces a website with the same name, whoever it belongs to.
            if (array_key_exists($domain, $there) && $there[$domain] !== $transfer->panel_user_id) {
                throw new BillingException(__(':domain is already on the new server, in another account.', ['domain' => $domain]));
            }
            $detail = $details[$domain] ?? throw new BillingException(__('dPanel gave no details of :domain.', ['domain' => $domain]));
            $isSupported = ($detail['supported'] ?? false) === true;
            $databases = count((array) ($detail['databases'] ?? []));
            $sites[] = [
                'domain' => $domain,
                'kind' => 'website',
                'type' => ($website['type'] ?? '') === 'sub' ? 'sub' : 'main',
                'parent_domain' => $detail['parent_domain'] ?? null,
                'php_version' => $website['php_version'] ?? null,
                'manage_dns' => (bool) ($website['manage_dns'] ?? false),
                'status' => $isSupported ? 'waiting' : 'skipped',
                'note' => match (true) {
                    ! $isSupported => (string) ($detail['unsupported_reason'] ?? 'dPanel cannot copy this website.'),
                    $databases > 1 => "It has {$databases} databases; dPanel copies only one of them.",
                    default => null,
                },
            ];
            $mailboxes = (int) ($detail['mailboxes'] ?? 0);
            if ($detail['has_mail'] ?? $mailboxes > 0) {
                $sites[] = $this->extra('mail', $domain, match (true) {
                    ! in_array('mail', $kinds, true) => "dPanel is too old on one of the servers to copy mail. Update both and copy again, or move the {$mailboxes} mailboxes by hand.",
                    ! $isSupported => 'The website must be on the new server first. Make it there, then move the mail by hand.',
                    default => null,
                });
            }
        }
        array_push($sites, ...$this->dnsZones($inventory['dns_zones'], $sites, $owner, in_array('dns', $kinds, true)));
        // A subdomain needs its main website to be there.
        $place = fn (array $site): array => [array_search($site['kind'], self::KINDS, true), $site['type'], $site['domain']];
        usort($sites, fn (array $a, array $b) => $place($a) <=> $place($b));
        $this->save($transfer, ['sites' => $sites]);
    }

    /**
     * The zones of the account, also those without a website.
     *
     * @param  list<array<mixed>>  $zones
     * @param  list<Site>  $sites
     * @return list<Site>
     */
    private function dnsZones(array $zones, array $sites, int $owner, bool $canCopy): array
    {
        $domains = array_column(array_filter($sites, fn (array $site) => ($site['kind'] ?? null) === 'website' && $site['type'] === 'main'), 'domain');
        if (! $canCopy) {
            // It may not say which zones there are.
            return array_map(fn (string $domain) => $this->extra('dns', $domain, 'dPanel is too old on one of the servers to copy DNS records. Update both and copy again, or add them by hand if this domain uses the DNS of the old server.'), $domains);
        }
        $all = array_column($sites, 'domain');
        $found = [];
        foreach ($zones as $zone) {
            $domain = (string) ($zone['domain'] ?? '');
            if ($domain !== '' && (($zone['owner_id'] ?? null) === $owner || in_array($domain, $all, true))) {
                $found[] = $this->extra('dns', $domain);
            }
        }

        return $found;
    }

    /**
     * @param  'dns'|'mail'  $kind
     * @param  string|null  $problem  why it cannot be copied
     * @return Site
     */
    private function extra(string $kind, string $domain, ?string $problem = null): array
    {
        return [
            'kind' => $kind, 'domain' => $domain, 'type' => 'main', 'parent_domain' => null, 'php_version' => null, 'manage_dns' => false,
            'status' => $problem === null ? 'waiting' : 'skipped', 'note' => $problem,
        ];
    }

    /** @param Site $site */
    private function copy(ServiceTransfer $transfer, int $index, array $site): int
    {
        $source = $this->from($transfer);
        $target = $this->to($transfer);
        $kind = $site['kind'] ?? 'website';

        if (! isset($site['export_id'])) {
            $export = $source->startExport($kind, $site['domain']);
            $this->saveSite($transfer, $index, ['status' => 'packing', 'export_id' => $this->id($export), 'since' => time()] + $site);

            return self::POLL_SECONDS;
        }

        if (! isset($site['upload_id'])) {
            $export = $source->export($site['export_id']);
            if (($export['status'] ?? null) === 'failed') {
                throw new BillingException(__('The old server could not pack :domain: :problem', ['domain' => $this->name($site), 'problem' => (string) ($export['message'] ?? '')]));
            }
            if (($export['status'] ?? null) !== 'ready') {
                return $this->wait($site);
            }
            $upload = $target->startUpload([
                'kind' => $kind,
                'size' => (int) ($export['size'] ?? 0),
                'total' => (int) ($export['total'] ?? 0),
                'sha256' => (string) ($export['sha256'] ?? ''),
                'site' => array_filter([
                    'domain' => $site['domain'], 'type' => $site['type'], 'parent_domain' => $site['parent_domain'],
                    'php_version' => $site['php_version'], 'owner_email' => $transfer->panel_email,
                ], fn (?string $value) => $value !== null),
                ...($kind === 'website' ? ['options' => ['manage_dns' => $site['manage_dns']]] : []),
            ]);
            $site = ['status' => 'copying', 'upload_id' => $this->id($upload), 'total' => (int) ($export['total'] ?? 0), 'next' => 0, 'note' => $this->note($site, [$export['warning'] ?? null])] + $site;
            $this->saveSite($transfer, $index, $site);

            return 0;
        }

        if (($site['next'] ?? 0) < ($site['total'] ?? 0)) {
            // The parts go through here one by one; nothing is kept on this server.
            $start = microtime(true);
            do {
                $next = $site['next'] ?? 0;
                $target->uploadChunk($site['upload_id'], $next, $source->exportChunk($site['export_id'], $next));
                $site['next'] = $next + 1;
                $this->saveSite($transfer, $index, $site);
            } while ($site['next'] < ($site['total'] ?? 0) && microtime(true) - $start < self::RUN_SECONDS);

            return 0;
        }

        if (! isset($site['completed_at'])) {
            $site = ['status' => 'importing', 'completed_at' => time(), 'since' => time()] + $site;
            $this->saveSite($transfer, $index, $site);
            try {
                $target->completeUpload($site['upload_id']);
            } catch (ProvisioningException $e) {
                // It goes on checking a large upload after we stopped listening.
                if (! $e->isUnreachable()) {
                    throw $e;
                }
            }

            return self::POLL_SECONDS;
        }

        $upload = $target->upload($site['upload_id']);
        switch ($upload['status'] ?? null) {
            case 'completed':
                $warnings = $upload['result']['warnings'] ?? null;
                $this->saveSite($transfer, $index, ['status' => 'done', 'note' => $this->note($site, is_array($warnings) ? $warnings : [])] + $site);
                // Else dPanel removes it itself after a day.
                rescue(fn () => $source->deleteExport($site['export_id']), report: false);

                return 0;
            case 'failed':
                throw new BillingException(__('The new server could not import :domain: :problem', ['domain' => $this->name($site), 'problem' => (string) ($upload['message'] ?? '')]));
            case 'uploading':
                if (time() - $site['completed_at'] > self::COMPLETE_SECONDS) {
                    // The request never arrived, or was cut off: ask again.
                    $this->saveSite($transfer, $index, ['completed_at' => null] + $site);
                }
        }

        return $this->wait($site);
    }

    /** Every copied website must be in the new account, not in that of the administrator. */
    private function mustHaveArrived(ServiceTransfer $transfer): void
    {
        $owners = array_column($this->to($transfer)->websites(), 'owner_id', 'domain');
        foreach ($transfer->sites ?? [] as $site) {
            if ($site['status'] === 'done' && ($site['kind'] ?? 'website') === 'website' && ($owners[$site['domain']] ?? null) !== $transfer->panel_user_id) {
                throw new BillingException(__(':domain was copied, but it is not in the account of the customer on the new server. Assign it in dPanel, then try again.', ['domain' => $site['domain']]));
            }
        }
    }

    /** @param Site $site */
    private function wait(array $site): int
    {
        if (time() - ($site['since'] ?? time()) > self::WAIT_HOURS * 3600) {
            throw new BillingException(__('dPanel is not ready with :domain after :hours hours. Check its queue worker.', ['domain' => $this->name($site), 'hours' => self::WAIT_HOURS]));
        }

        return self::POLL_SECONDS;
    }

    /** @param Site $site */
    private function name(array $site): string
    {
        return match ($site['kind'] ?? 'website') {
            'dns' => __('the DNS records of :domain', ['domain' => $site['domain']]),
            'mail' => __('the mail of :domain', ['domain' => $site['domain']]),
            default => $site['domain'],
        };
    }

    /**
     * What dPanel says the staff must know, after what is there already.
     *
     * @param  Site  $site
     * @param  array<mixed>  $warnings
     */
    private function note(array $site, array $warnings): ?string
    {
        $note = trim(implode(' ', [$site['note'], ...array_filter($warnings, is_string(...))]));

        return $note === '' ? null : mb_substr($note, 0, 2000);
    }

    /**
     * @param  Site  $site
     * @return Site
     */
    private function unstarted(array $site): array
    {
        unset($site['export_id'], $site['upload_id'], $site['total'], $site['next'], $site['completed_at'], $site['since']);
        if (($site['kind'] ?? 'website') !== 'website') {
            // Only warnings of the last time.
            $site['note'] = null;
        }

        return ['status' => 'waiting'] + $site;
    }

    /** @param array<string, mixed> $answer */
    private function id(array $answer): string
    {
        $id = $answer['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : throw new DpanelException('dPanel gave no ID back.');
    }

    /** @param Site $site */
    private function saveSite(ServiceTransfer $transfer, int $index, array $site): void
    {
        $sites = $transfer->sites ?? [];
        $sites[$index] = $site;
        $this->save($transfer, ['sites' => $sites]);
    }

    /** @param array<string, mixed> $values */
    private function save(ServiceTransfer $transfer, array $values): void
    {
        DB::transaction(function () use ($transfer, $values): void {
            if (ServiceTransfer::query()->lockForUpdate()->findOrFail($transfer->id)->status !== TransferStatus::Running) {
                throw new BillingException(__('This move was stopped.'));
            }
            $transfer->update($values);
        });
    }

    private function mustBeMovable(Service $service): void
    {
        if ($service->status !== ServiceStatus::Active) {
            throw new BillingException(__('This is not possible: the service is :status.', ['status' => $service->status->value]));
        }
        if ($this->services->openUpgrade($service) !== null) {
            throw new BillingException(__('An upgrade of this service is not finished. Cancel its invoice first.'));
        }
    }

    private function mustHaveStatus(ServiceTransfer $transfer, TransferStatus ...$allowed): void
    {
        if (! in_array($transfer->refresh()->status, $allowed, true)) {
            throw new BillingException(__('This move is :status now. Open the page again.', ['status' => $transfer->status->value]));
        }
    }

    private function from(ServiceTransfer $transfer): DpanelClient
    {
        return new DpanelClient($transfer->fromServer ?? throw new BillingException(__('The old server was removed.')));
    }

    private function to(ServiceTransfer $transfer): DpanelClient
    {
        return new DpanelClient($transfer->toServer ?? throw new BillingException(__('The new server was removed.')));
    }
}
