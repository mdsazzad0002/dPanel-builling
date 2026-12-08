<?php

namespace Tests\Feature\Services;

use App\Enums\ServiceStatus;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\ServerPicker;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Billing\BillingTestCase;

class PanelSyncTest extends BillingTestCase
{
    private Server $server;

    /** @var list<array{0: string, 1: array<string, mixed>}> what the panel was asked to change */
    private array $calls = [];

    /** @var array<string, mixed> */
    private array $inventory;

    private ?string $refuse = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = Server::query()->firstOrFail();
        $account = fn (int $id, string $email) => ['user_id' => $id, 'name' => 'Old', 'email' => $email, 'role' => 'general', 'external_id' => null, 'plan_slug' => null, 'status' => 'active', 'delete_after' => null, 'websites' => 0];
        $website = fn (string $id, ?int $owner = null) => ['id' => $id, 'domain' => "{$id}.test", 'type' => 'main', 'aliases' => [], 'owner_id' => $owner, 'protected' => false];
        $this->inventory = [
            'ok' => true,
            'accounts' => [$account(7, 'old@example.com'), $account(8, 'gone@example.com')],
            'websites' => [$website('a'), $website('b', 8)],
            'plans' => [['slug' => 'starter', 'name' => 'Starter', 'accounts' => 0], ['slug' => 'unused', 'name' => 'Unused', 'accounts' => 0]],
        ];
        Http::fake(function (Request $request) {
            $path = explode('/api/whmcs/v1/', $request->url())[1];
            if ($path === 'inventory') {
                return Http::response($this->inventory);
            }
            $this->calls[] = [$path, $request->data()];

            return $path === $this->refuse ? Http::response(['ok' => false, 'message' => 'No.'], 409) : Http::response(['ok' => true, 'account' => ['suspended' => false]]);
        });
    }

    /** @param array<string, mixed> $data */
    private function save(array $data): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.servers.sync.store', $this->server), $data);
    }

    /** @return array<string, mixed> */
    private function bill(): array
    {
        return ['user_id' => 7, 'email' => 'old@example.com', 'action' => 'bill', 'plan_id' => $this->plan->id, 'cycle' => 'monthly', 'next_due_at' => now()->addDays(20)->toDateString()];
    }

    public function test_looking_changes_nothing(): void
    {
        $this->actingAs($this->admin)->get(route('admin.servers.sync.show', $this->server))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/servers/Sync')->has('accounts', 2)->has('websites', 2)->where('packages.0.sold_as', 'Basic')->where('packages.1.sold_as', null)->has('plans', 1));
        $this->assertSame([], $this->calls);
        $this->actingAs($this->client)->get(route('admin.servers.sync.show', $this->server))->assertForbidden();
    }

    public function test_an_account_is_kept_and_billed(): void
    {
        $this->save(['accounts' => [$this->bill()]])->assertSessionHasNoErrors();

        $service = Service::query()->sole();
        $customer = User::query()->where('email', 'old@example.com')->sole();
        $this->assertSame([$customer->id, 7, ServiceStatus::Active, 100000], [$service->user_id, $service->panel_user_id, $service->status, $service->amount]);
        $this->assertTrue($service->next_due_at?->isSameDay(now()->addDays(20)));
        $this->assertSame(['account/adopt', ['user_id' => 7, 'email' => 'old@example.com', 'external_id' => $service->external_id, 'plan_slug' => 'starter']], $this->calls[0]);
        // One account for each email on a server, also without an order.
        $this->assertTrue(app(ServerPicker::class)->serversOf($customer)->contains($this->server->id));

        $this->inventory['accounts'][0]['external_id'] = $service->external_id;
        $this->save(['accounts' => [$this->bill()]]);
        $this->save(['accounts' => [['user_id' => 7, 'email' => 'old@example.com', 'action' => 'remove']], 'confirmed' => true]);
        $this->assertCount(1, $this->calls);
        $this->assertSame(1, Service::query()->count());
    }

    public function test_a_refusal_leaves_nothing_behind_and_the_others_go_on(): void
    {
        $this->refuse = 'account/adopt';
        $this->save(['accounts' => [$this->bill()], 'websites' => [['id' => 'a', 'domain' => 'a.test', 'action' => 'give', 'owner_id' => 7]]])->assertSessionHasNoErrors();

        $this->assertSame(0, Service::query()->count());
        $this->assertFalse(User::query()->where('email', 'old@example.com')->exists());
        $this->assertSame(['website/owner', ['website_id' => 'a', 'domain' => 'a.test', 'user_id' => 7]], $this->calls[1]);
        $this->assertSame('a', $this->server->keptItems()->sole()->ref);
    }

    public function test_removing_has_to_be_confirmed(): void
    {
        $data = ['accounts' => [['user_id' => 8, 'email' => 'gone@example.com', 'action' => 'remove']], 'websites' => [['id' => 'a', 'domain' => 'a.test', 'action' => 'remove']], 'packages' => [['slug' => 'unused', 'action' => 'remove']]];
        $this->save($data)->assertSessionHasErrors('sync');
        $this->assertSame([], $this->calls);

        $this->save($data + ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame(['website/remove', 'account/close', 'plans/delete'], array_column($this->calls, 0));
    }

    public function test_what_is_kept_or_sold_or_changed_is_not_removed(): void
    {
        $this->save(['websites' => [['id' => 'b', 'domain' => 'b.test', 'action' => 'keep']]])->assertSessionHasNoErrors();
        $this->save(['confirmed' => true,
            'accounts' => [['user_id' => 8, 'email' => 'gone@example.com', 'action' => 'remove'], ['user_id' => 7, 'email' => 'other@example.com', 'action' => 'remove']],
            'websites' => [['id' => 'a', 'domain' => 'other.test', 'action' => 'remove']],
            'packages' => [['slug' => 'starter', 'action' => 'remove']],
        ])->assertSessionHasNoErrors();
        $this->assertSame([], $this->calls);
    }

    public function test_a_bill_needs_a_plan_and_a_day_to_come(): void
    {
        $this->save(['accounts' => [['next_due_at' => now()->subDay()->toDateString(), 'plan_id' => null] + $this->bill()]])
            ->assertSessionHasErrors(['accounts.0.next_due_at', 'accounts.0.plan_id']);
        $this->save([])->assertSessionHasErrors('sync');
    }
}
