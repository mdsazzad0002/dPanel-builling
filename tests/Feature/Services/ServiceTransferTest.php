<?php

namespace Tests\Feature\Services;

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\ServiceStatus;
use App\Enums\TransferStatus;
use App\Jobs\RunServiceTransfer;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\User;
use App\Notifications\ServiceChanged;
use App\Notifications\ServiceNeedsAttention;
use App\Services\Billing\ServiceRenewer;
use App\Services\Provisioning\ServiceMover;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Billing\BillingTestCase;

/** Hosting that changes servers or customers, against two dPanel servers that keep their accounts in memory. */
class ServiceTransferTest extends BillingTestCase
{
    private const SCOPES = ['websites:read', 'migration:read', 'migration:write'];

    private Server $old;

    private Server $new;

    private Service $service;

    /** @var array<string, array{accounts: array<string, array<string, mixed>>, websites: array<string, array<string, mixed>>, zones: array<string, array{owner_id: int, content: string}>, mail: array<string, string>, kinds: list<string>, role: string, scopes: list<string>, chunk: int}> by host */
    private array $panels;

    /** @var array<string, array<string, mixed>> exports and uploads by ID */
    private array $packages = [];

    /** @var list<string> "host METHOD path" */
    private array $calls = [];

    /** @var array<string, array{0: int, 1: string}> "host path" => answer instead of the usual one */
    private array $broken = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->old = Server::query()->sole();
        $this->old->update(['name' => 'Old', 'url' => 'https://old.test']);
        $this->new = $this->addServer(['name' => 'New', 'url' => 'https://new.test']);
        $this->service = $this->hosting($this->client);

        $panel = ['accounts' => [], 'websites' => [], 'zones' => [], 'mail' => [], 'kinds' => ['website', 'files', 'panel', 'mail', 'dns'], 'role' => 'admin', 'scopes' => self::SCOPES, 'chunk' => 4];
        $this->panels = ['old.test' => $panel, 'new.test' => $panel];
        $this->panels['old.test']['accounts'][$this->service->external_id] = ['user_id' => 7, 'email' => $this->client->email, 'status' => 'active', 'delete_after' => null];
        $this->panels['old.test']['websites'] = [
            'blog.shop.test' => $this->website(7, ['type' => 'sub', 'parent_domain' => 'shop.test', 'content' => 'blog']),
            'node.test' => $this->website(7, ['supported' => false, 'unsupported_reason' => 'Node apps are not copied yet.']),
            'other.test' => $this->website(8, ['content' => 'of somebody else']),
            'shop.test' => $this->website(7, ['content' => 'files and database', 'mailboxes' => 2, 'databases' => ['a', 'b'], 'manage_dns' => true]),
        ];
        $this->panels['old.test']['zones'] = [
            'other.test' => ['owner_id' => 8, 'content' => 'of somebody else'],
            'parked.test' => ['owner_id' => 7, 'content' => 'parked records'],
            'shop.test' => ['owner_id' => 7, 'content' => 'shop records'],
        ];
        $this->panels['old.test']['mail'] = ['other.test' => 'of somebody else', 'shop.test' => 'two letters'];
        Http::fake(fn (Request $request) => $this->panel($request));
        $this->actingAs($this->admin);
    }

    private function hosting(User $user): Service
    {
        $service = new Service([
            'plan_id' => $this->plan->id, 'server_id' => $this->old->id, 'external_id' => 'ext-'.uniqid(), 'panel_user_id' => 7, 'plan_name' => 'Basic',
            'package_slug' => 'starter', 'cycle' => 'monthly', 'currency' => 'BDT', 'amount' => 100000, 'status' => ServiceStatus::Active,
            'activated_at' => now(), 'next_due_at' => now()->addMonth(),
        ]);
        $service->user_id = $user->id;
        $service->save();
        $user->orders()->create(['status' => OrderStatus::Paid, 'currency' => 'BDT', 'total' => 100000])->items()->create([
            'service_id' => $service->id, 'plan_id' => $this->plan->id, 'server_id' => $this->old->id, 'plan_name' => 'Basic',
            'package_slug' => 'starter', 'cycle' => 'monthly', 'amount' => 100000, 'fulfilled_at' => now(),
        ]);

        return $service;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function website(int $owner, array $values = []): array
    {
        return $values + ['owner_id' => $owner, 'type' => 'main', 'parent_domain' => null, 'php_version' => '8.3', 'manage_dns' => false, 'content' => '', 'mailboxes' => 0, 'databases' => [], 'supported' => true, 'unsupported_reason' => null];
    }

    private function panel(Request $request): PromiseInterface
    {
        $host = (string) parse_url($request->url(), PHP_URL_HOST);
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $this->calls[] = "{$host} {$request->method()} {$path}";
        if (isset($this->broken["{$host} {$path}"])) {
            [$status, $message] = $this->broken["{$host} {$path}"];

            return Http::response(['ok' => false, 'message' => $message], $status);
        }
        $panel = &$this->panels[$host];
        $list = fn (callable $present) => array_values(array_map($present, array_keys($panel['websites']), $panel['websites']));
        if (str_starts_with($path, '/api/whmcs/v1/')) {
            return $this->account($panel, substr($path, strlen('/api/whmcs/v1/')), $request->data());
        }
        $this->assertSame('Bearer dp-api-test', $request->header('Authorization')[0]);
        $path = substr($path, strlen('/api/v1/'));
        if (preg_match('#^migration/exports/([^/]+)/chunks/(\d+)$#', $path, $m)) {
            $bytes = str_split($this->packages[$m[1]]['content'], $panel['chunk'])[(int) $m[2]];

            return Http::response($bytes, 200, ['X-Chunk-Sha256' => hash('sha256', $bytes)]);
        }
        if (preg_match('#^migration/uploads/([^/]+)/chunks/(\d+)$#', $path, $m)) {
            $parts = array_column($request->data(), 'contents', 'name');
            $this->assertSame(hash('sha256', $parts['chunk']), $parts['sha256']);
            $this->packages[$m[1]]['parts'][(int) $m[2]] = $parts['chunk'];

            return Http::response(['data' => ['index' => (int) $m[2]]]);
        }
        $data = match (true) {
            $path === 'me' => ['user' => ['role' => $panel['role']], 'token' => ['usable_scopes' => $panel['scopes']]],
            $path === 'websites' => $list(fn (string $domain, array $site) => ['domain' => $domain] + $site),
            $path === 'migration/handshake' => ['chunk_size' => $panel['chunk'], 'kinds' => $panel['kinds']],
            $path === 'migration/inventory' => [
                'websites' => $list(fn (string $domain, array $site) => ['domain' => $domain, 'has_mail' => isset($panel['mail'][$domain])] + $site),
                'dns_zones' => array_map(fn (string $domain, array $zone) => ['domain' => $domain, 'owner_id' => $zone['owner_id']], array_keys($panel['zones']), $panel['zones']),
            ],
            $path === 'migration/exports' => $this->package(['status' => 'queued', 'content' => match ($request['kind']) {
                'website' => $panel['websites'][$request['domain']]['content'],
                'dns' => $panel['zones'][$request['domain']]['content'],
                'mail' => $panel['mail'][$request['domain']],
            }]),
            $path === 'migration/uploads' => $this->package(['status' => 'uploading', 'parts' => []] + $request->data()),
            str_ends_with($path, '/complete') => $this->import($panel, explode('/', $path)[2]),
            $request->method() === 'DELETE' => [],
            str_starts_with($path, 'migration/exports/') => $this->packed($panel['chunk'], basename($path)),
            str_starts_with($path, 'migration/uploads/') => $this->packages[basename($path)],
            default => $this->fail("Unexpected call: {$path}"),
        };

        return Http::response(['data' => $data]);
    }

    /**
     * @param  array<string, mixed>  $panel
     * @param  array<string, string>  $data
     */
    private function account(array &$panel, string $action, array $data): PromiseInterface
    {
        $id = $data['external_id'];
        $account = $panel['accounts'][$id] ?? null;
        if ($action === 'provision') {
            foreach ($panel['accounts'] as $otherId => $other) {
                if ($otherId !== $id && $other['email'] === $data['email']) {
                    return Http::response(['ok' => false, 'message' => 'Email already in use.'], 409);
                }
            }
            $account = ['user_id' => $account['user_id'] ?? 70, 'email' => $data['email'], 'status' => 'active', 'delete_after' => $account['delete_after'] ?? null];
        } elseif ($account === null) {
            return Http::response(['ok' => false, 'message' => 'Account not found.'], 404);
        } else {
            $account = match ($action) {
                'account/terminate' => ['status' => 'terminated', 'delete_after' => now()->addDays(30)->toIso8601String()],
                'account/unsuspend' => ['status' => 'active', 'delete_after' => null],
                'account/change-plan' => ['plan_slug' => $data['plan_slug']],
                default => $this->fail("Unexpected action: {$action}"),
            } + $account;
        }
        $panel['accounts'][$id] = $account;

        return Http::response(['ok' => true, 'account' => $account]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function package(array $values): array
    {
        $id = 'package-'.count($this->packages);

        return $this->packages[$id] = ['id' => $id] + $values;
    }

    /** @return array<string, mixed> ready when it is asked for the second time */
    private function packed(int $chunk, string $id): array
    {
        $package = $this->packages[$id];
        $this->packages[$id]['status'] = 'ready';

        return $package + ['size' => strlen($package['content']), 'total' => count(str_split($package['content'], $chunk)), 'sha256' => hash('sha256', $package['content']), 'warning' => ''];
    }

    /**
     * @param  array<string, mixed>  $panel
     * @return array<string, mixed>
     */
    private function import(array &$panel, string $id): array
    {
        $package = $this->packages[$id];
        $content = implode('', $package['parts']);
        $this->assertSame($package['sha256'], hash('sha256', $content));
        $site = $package['site'];
        $owner = collect($panel['accounts'])->firstWhere('email', $site['owner_email'])['user_id'] ?? 1;
        if ($package['kind'] !== 'website') {
            if ($package['kind'] === 'dns') {
                $panel['zones'][$site['domain']] = ['owner_id' => $owner, 'content' => $content];
            } else {
                // As dPanel: the website first, and the zone for the key.
                $this->assertArrayHasKey($site['domain'], $panel['websites']);
                $this->assertArrayHasKey($site['domain'], $panel['zones']);
                $panel['mail'][$site['domain']] = $content;
            }

            return $this->packages[$id] = ['status' => 'completed', 'result' => ['warnings' => $package['kind'] === 'dns' ? ["{$site['domain']} has one odd record."] : []]] + $package;
        }
        if ($site['type'] === 'sub') {
            $this->assertArrayHasKey($site['parent_domain'], $panel['websites']);
        }
        $panel['websites'][$site['domain']] = $this->website($owner, ['type' => $site['type'], 'parent_domain' => $site['parent_domain'] ?? null, 'content' => $content, 'manage_dns' => $package['options']['manage_dns']]);

        return $this->packages[$id] = ['status' => 'completed'] + $package;
    }

    private function start(?Service $service = null): ServiceTransfer
    {
        $this->post(route('admin.transfers.store', $service ?? $this->service), ['server_id' => $this->new->id])->assertSessionHasNoErrors();

        return ServiceTransfer::query()->latest('id')->firstOrFail();
    }

    /** Works through it as the queue does. */
    private function work(ServiceTransfer $transfer): ServiceTransfer
    {
        for ($i = 0; $i < 100; $i++) {
            $job = new RunServiceTransfer($transfer->refresh());
            $job->withFakeQueueInteractions();
            $job->handle(app(ServiceMover::class));
            if ($job->job?->hasFailed()) {
                $job->failed($job->job->failedWith);
            }
            if ($transfer->refresh()->status !== TransferStatus::Running) {
                return $transfer;
            }
        }
        $this->fail('It never ends.');
    }

    private function confirm(ServiceTransfer $transfer): void
    {
        $this->post(route('admin.transfers.confirm', $transfer), ['checked' => '1'])->assertSessionHasNoErrors();
    }

    public function test_clients_are_refused_everywhere(): void
    {
        $transfer = $this->start();
        $this->calls = [];
        $this->actingAs($this->client);

        $this->get(route('admin.transfers.index'))->assertForbidden();
        $this->get(route('admin.servers.revoke.show', $this->old))->assertForbidden();
        foreach (['store', 'move'] as $action) {
            $this->post(route("admin.servers.revoke.{$action}", $this->old))->assertForbidden();
        }
        foreach (['again', 'confirm', 'cancel', 'close'] as $action) {
            $this->post(route("admin.transfers.{$action}", $transfer))->assertForbidden();
        }
        $this->post(route('admin.transfers.store', $this->service))->assertForbidden();
        $this->post(route('admin.services.owner', $this->service))->assertForbidden();
        $this->assertSame([], $this->calls);
    }

    public function test_the_websites_are_copied_and_nothing_changes_before_it_is_confirmed(): void
    {
        $transfer = $this->start();
        Queue::assertPushed(RunServiceTransfer::class, 1);
        $this->assertSame(TransferStatus::Review, $this->work($transfer)->status);

        $there = $this->panels['new.test'];
        $this->assertSame(['shop.test', 'blog.shop.test'], array_keys($there['websites']));
        $this->assertSame(['files and database', 'blog'], array_column($there['websites'], 'content'));
        $this->assertSame([70, 70], array_column($there['websites'], 'owner_id'));
        $this->assertSame([true, false], array_column($there['websites'], 'manage_dns'));

        $this->assertSame($this->old->id, $this->service->refresh()->server_id);
        $this->assertSame('active', $this->panels['old.test']['accounts'][$this->service->external_id]['status']);
        Notification::assertNothingSent();

        $this->get(route('admin.services.show', $this->service))->assertInertia(fn (Assert $page) => $page
            ->where('transfer.status', 'review')->where('transfer.from', 'Old')->where('transfer.to', 'New')
            ->has('transfer.sites', 6)
            ->where('transfer.sites.0', ['kind' => 'website', 'domain' => 'node.test', 'status' => 'skipped', 'note' => 'Node apps are not copied yet.', 'percent' => null])
            ->where('transfer.sites.1', ['kind' => 'website', 'domain' => 'shop.test', 'status' => 'done', 'note' => 'It has 2 databases; dPanel copies only one of them.', 'percent' => 100])
            ->where('can.move', false)->where('can.change_owner', false)->where('can.terminate', false));
        $this->get(route('admin.transfers.index', ['filter' => 'attention', 'search' => 'shop.test']))
            ->assertInertia(fn (Assert $page) => $page->component('admin/transfers/Index')->has('transfers.data', 1)->where('staff_todo.transfers', 1));
    }

    public function test_confirm_moves_the_service_and_closes_the_old_account(): void
    {
        $transfer = $this->work($this->start());
        $this->post(route('admin.transfers.confirm', $transfer))->assertSessionHasErrors('checked');
        $this->assertSame(TransferStatus::Review, $transfer->refresh()->status);

        $this->confirm($transfer);

        $this->assertSame([$this->new->id, 70, ServiceStatus::Active], [$this->service->refresh()->server_id, $this->service->panel_user_id, $this->service->status]);
        $this->assertSame('terminated', $this->panels['old.test']['accounts'][$this->service->external_id]['status']);
        $this->assertSame('active', $this->panels['new.test']['accounts'][$this->service->external_id]['status']);
        $this->assertSame($this->new->id, OrderItem::holdingPlace()->sole()->server_id);
        $this->assertSame([TransferStatus::Completed, $this->old->id], [$transfer->refresh()->status, $transfer->extra_server_id]);
        Notification::assertSentTo($this->client, ServiceChanged::class, fn (ServiceChanged $mail) => str_contains((string) $mail->toMail($this->client)->render(), 'new.test'));

        $this->post(route('admin.transfers.confirm', $transfer), ['checked' => '1'])->assertSessionHasErrors('service');
    }

    public function test_the_customer_cannot_order_on_either_server_until_the_old_account_is_deleted(): void
    {
        $this->confirm($this->work($this->start()));
        // Closed hosting does not stop a new order, its account on the server does.
        $this->service->refresh()->update(['status' => ServiceStatus::Terminated, 'delete_after' => now()->addDays(90)]);

        $this->order()->assertSessionHasErrors('order');
        $this->travel(33)->days();
        $this->order()->assertSessionHasNoErrors();
        $this->assertSame($this->old->id, OrderItem::query()->latest('id')->value('server_id'));
    }

    public function test_an_old_account_that_could_not_be_closed_can_be_closed_later(): void
    {
        $transfer = $this->work($this->start());
        $path = 'old.test /api/whmcs/v1/account/terminate';
        $this->broken[$path] = [503, 'The panel is busy.'];

        $this->post(route('admin.transfers.confirm', $transfer), ['checked' => '1'])->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'warning');
        $this->assertSame($this->new->id, $this->service->refresh()->server_id);
        $this->assertTrue($transfer->refresh()->hasAccountToClose());
        $this->post(route('admin.transfers.store', $this->service), ['server_id' => $this->old->id])->assertSessionHasErrors('service');
        $this->post(route('admin.transfers.close', $transfer))->assertSessionHasErrors(['service' => 'The panel is busy.']);

        $this->broken = [];
        $this->post(route('admin.transfers.close', $transfer))->assertSessionHasNoErrors();
        $this->assertFalse($transfer->refresh()->hasAccountToClose());
        $this->assertSame('terminated', $this->panels['old.test']['accounts'][$this->service->external_id]['status']);
        $this->assertSame('active', $this->panels['new.test']['accounts'][$this->service->external_id]['status']);
    }

    public function test_it_can_go_back_to_the_account_it_left(): void
    {
        $this->confirm($this->work($this->start()));
        $this->post(route('admin.transfers.store', $this->service), ['server_id' => $this->old->id])->assertSessionHasNoErrors();
        $back = ServiceTransfer::query()->latest('id')->firstOrFail();
        $this->assertSame(TransferStatus::Review, $this->work($back)->status);
        // Else dPanel would delete it after 30 days.
        $this->assertNull($this->panels['old.test']['accounts'][$this->service->external_id]['delete_after']);

        $this->confirm($back);
        $this->assertSame([$this->old->id, 7], [$this->service->refresh()->server_id, $this->service->panel_user_id]);
        $this->assertSame('active', $this->panels['old.test']['accounts'][$this->service->external_id]['status']);
        $this->assertSame('terminated', $this->panels['new.test']['accounts'][$this->service->external_id]['status']);
    }

    public function test_cancel_closes_only_the_new_account_and_it_can_start_again(): void
    {
        $transfer = $this->work($this->start());
        $this->post(route('admin.transfers.cancel', $transfer))->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');

        $this->assertSame(TransferStatus::Cancelled, $transfer->refresh()->status);
        $this->assertSame($this->old->id, $this->service->refresh()->server_id);
        $this->assertSame('active', $this->panels['old.test']['accounts'][$this->service->external_id]['status']);
        $this->assertSame('terminated', $this->panels['new.test']['accounts'][$this->service->external_id]['status']);

        $this->assertSame(TransferStatus::Review, $this->work($this->start())->status);
        $this->assertSame('active', $this->panels['new.test']['accounts'][$this->service->external_id]['status']);
    }

    public function test_a_job_that_is_still_queued_does_nothing_after_a_cancel(): void
    {
        $transfer = $this->start();
        $this->post(route('admin.transfers.cancel', $transfer))->assertSessionHasNoErrors();
        // Nothing was made there yet.
        $this->assertNull($transfer->refresh()->extra_server_id);
        $this->calls = [];

        $this->work($transfer);
        $this->assertSame([], $this->calls);
    }

    public function test_a_website_of_somebody_else_on_the_new_server_is_never_replaced(): void
    {
        $this->panels['new.test']['websites']['shop.test'] = $this->website(99, ['content' => 'theirs']);

        $transfer = $this->work($this->start());

        $this->assertSame(TransferStatus::Failed, $transfer->status);
        $this->assertStringContainsString('shop.test', (string) $transfer->error);
        $this->assertSame('theirs', $this->panels['new.test']['websites']['shop.test']['content']);
        $this->assertSame([], $this->packages);
        Notification::assertSentTo($this->admin, ServiceNeedsAttention::class);
        $this->post(route('admin.transfers.confirm', $transfer), ['checked' => '1'])->assertSessionHasErrors('service');
    }

    public function test_after_a_failure_it_goes_on_with_what_is_left(): void
    {
        $transfer = $this->start();
        $this->broken['new.test /api/v1/migration/uploads/package-3'] = [422, 'The disk is full.'];
        $this->assertSame(TransferStatus::Failed, $this->work($transfer)->status);
        $this->assertSame(['skipped', 'done', 'importing', 'waiting', 'waiting', 'waiting'], array_column($transfer->sites ?? [], 'status'));

        $this->broken = [];
        $this->calls = [];
        $this->post(route('admin.transfers.again', $transfer))->assertSessionHasNoErrors();
        $this->assertSame(TransferStatus::Review, $this->work($transfer)->status);
        // The subdomain, two zones and the mail; not shop.test again.
        $this->assertCount(4, array_filter($this->calls, fn (string $call) => $call === 'old.test POST /api/v1/migration/exports'));

        // What changed since then comes along when it is copied again.
        $this->panels['old.test']['websites']['shop.test']['content'] = 'a new order';
        $this->post(route('admin.transfers.again', $transfer))->assertSessionHasNoErrors();
        $this->assertSame(TransferStatus::Review, $this->work($transfer)->status);
        $this->assertSame('a new order', $this->panels['new.test']['websites']['shop.test']['content']);
    }

    public function test_dns_records_and_mail_of_the_account_are_copied_after_its_websites(): void
    {
        $transfer = $this->work($this->start());

        $this->assertSame(TransferStatus::Review, $transfer->status, (string) $transfer->error);
        $this->assertSame(['dns parked.test', 'dns shop.test', 'mail shop.test'], array_map(fn (array $site) => ($site['kind'] ?? '').' '.$site['domain'], array_slice($transfer->sites ?? [], 3)));
        $this->assertSame(['parked.test' => ['owner_id' => 70, 'content' => 'parked records'], 'shop.test' => ['owner_id' => 70, 'content' => 'shop records']], $this->panels['new.test']['zones']);
        $this->assertSame(['shop.test' => 'two letters'], $this->panels['new.test']['mail']);
        $this->assertSame('shop.test has one odd record.', $transfer->sites[4]['note'] ?? null);
    }

    public function test_only_new_mail_can_be_copied_while_the_websites_are_used_on_the_new_server(): void
    {
        $transfer = $this->start();
        $this->post(route('admin.transfers.again', $transfer), ['only_mail' => '1'])->assertSessionHasErrors('service');
        $this->work($transfer);
        $this->panels['new.test']['websites']['shop.test']['content'] = 'an order on the new server';
        $this->panels['old.test']['mail']['shop.test'] = 'three letters';

        $this->post(route('admin.transfers.again', $transfer), ['only_mail' => '1'])->assertSessionHasNoErrors();

        $this->assertSame(TransferStatus::Review, $this->work($transfer)->status);
        $this->assertSame('three letters', $this->panels['new.test']['mail']['shop.test']);
        $this->assertSame('an order on the new server', $this->panels['new.test']['websites']['shop.test']['content']);
    }

    public function test_an_older_dpanel_still_moves_websites_and_the_rest_is_listed_as_not_copied(): void
    {
        $this->panels['new.test']['kinds'] = ['website', 'files', 'panel'];

        $transfer = $this->work($this->start());

        $this->assertSame(TransferStatus::Review, $transfer->status);
        $this->assertSame([[], []], [$this->panels['new.test']['zones'], $this->panels['new.test']['mail']]);
        $left = array_slice($transfer->sites ?? [], 3);
        $this->assertSame(['dns node.test skipped', 'dns shop.test skipped', 'mail shop.test skipped'], array_map(fn (array $site) => "{$site['kind']} {$site['domain']} {$site['status']}", $left));
        $this->assertStringContainsString('2 mailboxes by hand', (string) $left[2]['note']);

        // Once dPanel is updated the same move takes them along.
        $this->panels['new.test']['kinds'] = $this->panels['old.test']['kinds'];
        $this->post(route('admin.transfers.again', $transfer))->assertSessionHasNoErrors();
        $this->work($transfer);
        $this->assertSame(['shop.test'], array_keys($this->panels['new.test']['mail']));
    }

    public function test_lost_jobs_are_queued_again(): void
    {
        $this->start();
        $this->artisan('billing:fulfil-orders');
        Queue::assertPushedTimes(RunServiceTransfer::class, 1);
        $this->travel(11)->minutes();
        $this->artisan('billing:fulfil-orders');
        Queue::assertPushedTimes(RunServiceTransfer::class, 2);
    }

    public function test_it_does_not_start_without_the_rights_to_see_and_copy_everything(): void
    {
        $refused = function (string $problem): void {
            $this->post(route('admin.transfers.store', $this->service), ['server_id' => $this->new->id])->assertSessionHasErrors('service');
            $this->assertStringContainsString($problem, session('errors')->first('service'));
        };
        $this->panels['old.test']['role'] = 'reseller';
        $refused('administrator');
        $this->panels['old.test']['role'] = 'admin';
        $this->panels['new.test']['scopes'] = ['websites:read', 'migration:read'];
        $refused('migration:write');
        $this->panels['new.test']['scopes'] = self::SCOPES;
        $this->panels['new.test']['chunk'] = 5;
        $refused('Update dPanel');
        $this->new->update(['api_token' => null]);
        $refused('no API token');
        $this->assertDatabaseCount('service_transfers', 0);
        Queue::assertNothingPushed();
    }

    public function test_the_new_server_must_be_able_to_take_it(): void
    {
        $refused = fn () => $this->post(route('admin.transfers.store', $this->service), ['server_id' => $this->new->id])->assertSessionHasErrors('service');

        $this->new->update(['is_active' => false]);
        $refused();
        $this->new->update(['is_active' => true, 'max_accounts' => 0]);
        $refused();
        $this->new->update(['max_accounts' => null]);
        $this->new->packages()->update(['slug' => 'other']);
        $refused();
        $this->new->packages()->update(['slug' => 'starter']);
        $this->hosting($this->client)->orderItems()->update(['server_id' => $this->new->id]);
        $refused();
        $this->service->update(['status' => ServiceStatus::Suspended]);
        $refused();
        $this->assertDatabaseCount('service_transfers', 0);
    }

    public function test_hosting_that_moves_cannot_be_terminated_moved_again_or_given_away(): void
    {
        $this->start();
        $this->post(route('admin.services.terminate', $this->service))->assertSessionHasErrors('service');
        $this->post(route('admin.transfers.store', $this->service), ['server_id' => $this->new->id])->assertSessionHasErrors('service');
        $this->post(route('admin.services.owner', $this->service), ['email' => User::factory()->create()->email])->assertSessionHasErrors('service');
        $this->assertSame([ServiceStatus::Active, $this->client->id], [$this->service->refresh()->status, $this->service->user_id]);
    }

    public function test_a_plan_that_changed_during_the_copy_is_also_changed_on_the_new_server(): void
    {
        $transfer = $this->work($this->start());
        $this->service->update(['package_slug' => 'bigger']);
        $this->confirm($transfer);
        $this->assertSame('bigger', $this->panels['new.test']['accounts'][$this->service->external_id]['plan_slug']);
    }

    public function test_another_customer_gets_the_hosting(): void
    {
        $this->service->update(['next_due_at' => now()->addDays(5)]);
        $invoice = app(ServiceRenewer::class)->invoice($this->service);
        $to = User::factory()->create();

        $this->post(route('admin.services.owner', $this->service), ['email' => 'nobody@example.test'])->assertSessionHasErrors('email');
        $this->post(route('admin.services.owner', $this->service), ['email' => $this->client->email])->assertSessionHasErrors('service');
        $this->post(route('admin.services.owner', $this->service), ['email' => $to->email, 'note' => 'Sold the shop'])->assertSessionHasNoErrors();

        $this->assertSame($to->id, $this->service->refresh()->user_id);
        $this->assertSame($to->email, $this->panels['old.test']['accounts'][$this->service->external_id]['email']);
        $this->assertSame(InvoiceStatus::Cancelled, $invoice?->refresh()->status);
        $this->assertSame($to->id, app(ServiceRenewer::class)->invoice($this->service)?->user_id);
        Notification::assertSentTo($this->client, ServiceChanged::class, fn (ServiceChanged $mail) => $mail->event === 'given' && $mail->toMail($this->client)->actionUrl === route('services.index'));
        Notification::assertSentTo($to, ServiceChanged::class, fn (ServiceChanged $mail) => $mail->event === 'received');
        $this->assertDatabaseHas('service_events', ['action' => 'owner_changed', 'user_id' => $this->admin->id, 'note' => "{$this->client->email} to {$to->email}. Sold the shop"]);

        $this->actingAs($this->client)->get(route('services.show', $this->service))->assertNotFound();
        $this->actingAs($to)->get(route('services.show', $this->service))->assertOk();

        // The place on the server went with it.
        $this->new->update(['is_active' => false]);
        $this->order(user: $to)->assertSessionHasErrors('order');
        $this->order(user: $this->client)->assertSessionHasNoErrors();
    }

    public function test_hosting_is_not_given_away_when_that_would_go_wrong(): void
    {
        $to = User::factory()->create();
        $give = fn () => $this->post(route('admin.services.owner', $this->service), ['email' => $to->email])->assertSessionHasErrors('service');

        $this->service->update(['status' => ServiceStatus::Suspended]);
        $give();
        $this->service->update(['status' => ServiceStatus::Active]);

        $theirs = $this->hosting($to);
        $give();
        $theirs->orderItems()->delete();
        $theirs->delete();

        app(ServiceRenewer::class)->invoice($this->service);
        $invoice = Invoice::query()->sole();
        $invoice->payments()->create(['gateway' => 'manual', 'reference' => 'a', 'status' => 'review', 'currency' => 'BDT', 'amount' => 100]);
        $give();
        $invoice->payments()->delete();

        $this->broken['old.test /api/whmcs/v1/provision'] = [409, 'Email already in use.'];
        $give();
        $this->assertSame($this->client->id, $this->service->refresh()->user_id);
        Notification::assertNotSentTo($to, ServiceChanged::class);
    }

    public function test_a_server_is_revoked_once_its_hosting_has_moved(): void
    {
        $blocked = $this->hosting(User::factory()->create());
        $suspended = $this->hosting(User::factory()->create());
        $suspended->update(['status' => ServiceStatus::Suspended]);
        $move = fn () => $this->post(route('admin.servers.revoke.move', $this->old), ['server_id' => $this->new->id]);

        $move()->assertSessionHasErrors('server_id');
        $this->post(route('admin.servers.revoke.store', $this->old))->assertRedirect(route('admin.servers.revoke.show', $this->old));
        $this->assertFalse($this->old->refresh()->is_active);
        $this->get(route('admin.servers.revoke.show', $this->old))->assertInertia(fn (Assert $page) => $page
            ->component('admin/servers/Revoke')->has('services', 3)->where('movable', 2)
            ->where('targets', [['id' => $this->new->id, 'name' => 'New']])->where('can_remove', false));

        // One problem does not stop the others.
        $this->new->update(['max_accounts' => 1]);
        $move()->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'warning')->assertInertiaFlash('problems');
        $transfer = ServiceTransfer::query()->sole();
        $this->assertSame($this->service->id, $transfer->service_id);
        $this->confirm($this->work($transfer));

        $remove = fn (array $data = []) => $this->delete(route('admin.servers.destroy', $this->old), $data);
        $remove(['forget_closed' => '1'])->assertRedirect(route('admin.servers.revoke.show', $this->old));
        $this->assertModelExists($this->old);

        Service::query()->whereKey([$blocked->id, $suspended->id])->update(['status' => ServiceStatus::Terminated, 'delete_after' => now()->subMonth()]);
        $this->get(route('admin.servers.revoke.show', $this->old))->assertInertia(fn (Assert $page) => $page->where('can_remove', true)->where('closed', 1));
        // The old account of the hosting that moved can still be looked at.
        $remove()->assertRedirect(route('admin.servers.revoke.show', $this->old));
        $this->assertModelExists($this->old);
        $remove(['forget_closed' => '1'])->assertRedirect(route('admin.servers.index'));
        $this->assertModelMissing($this->old);
        $this->assertSame($this->new->id, $this->service->refresh()->server_id);
        $this->assertNull($transfer->refresh()->extra_server_id);
        $this->get(route('admin.services.show', $this->service))->assertOk();
    }
}
