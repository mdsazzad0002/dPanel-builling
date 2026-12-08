<?php

namespace Tests\Feature\Services;

use App\Enums\OrderStatus;
use App\Enums\ServiceStatus;
use App\Jobs\FulfilOrderItem;
use App\Models\ActivityLog;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Billing\BillingTestCase;

class AdminServiceTest extends BillingTestCase
{
    /** @param array<string, mixed> $values */
    private function service(array $values = [], ?User $user = null): Service
    {
        $service = new Service($values + [
            'plan_id' => $this->plan->id, 'server_id' => Server::query()->value('id'), 'external_id' => 'billing-'.uniqid(),
            'plan_name' => 'Basic', 'package_slug' => 'starter', 'cycle' => 'monthly', 'currency' => 'BDT', 'amount' => 100000,
            'status' => ServiceStatus::Active, 'panel_user_id' => 7, 'activated_at' => now(), 'next_due_at' => now()->addMonth(),
        ]);
        $service->user_id = ($user ?? $this->client)->id;
        $service->save();

        return $service;
    }

    /** @param array<string, mixed> $values */
    private function item(Service $service, array $values = [], OrderStatus $status = OrderStatus::Paid): OrderItem
    {
        $order = $service->user->orders()->create(['status' => $status, 'currency' => 'BDT', 'total' => 100000]);

        return $order->items()->create($values + [
            'service_id' => $service->id, 'plan_id' => $this->plan->id, 'server_id' => $service->server_id, 'plan_name' => 'Basic',
            'package_slug' => 'starter', 'cycle' => 'monthly', 'amount' => 100000, 'error' => 'The email is taken.',
        ]);
    }

    private function biggerPlan(string $package = 'starter'): Plan
    {
        $plan = Plan::factory()->create(['name' => 'Pro', 'package_slug' => $package]);
        $plan->prices()->create(['currency' => 'BDT', 'cycle' => 'monthly', 'amount' => 200000]);
        $plan->servers()->attach(Server::query()->value('id'));

        return $plan;
    }

    private function fakePanel(string $action, string $status, ?string $deleteAfter = null): void
    {
        Http::fake(["*/api/whmcs/v1/account/{$action}" => Http::response(['ok' => true, 'account' => [
            'external_id' => 'x', 'status' => $status, 'user_id' => 7, 'email' => 'a@b.test', 'plan_slug' => 'starter', 'delete_after' => $deleteAfter,
        ]])]);
    }

    public function test_clients_are_refused_everywhere(): void
    {
        $service = $this->service();
        $this->actingAs($this->client);

        $this->get(route('admin.services.index'))->assertForbidden();
        $this->get(route('admin.services.show', $service))->assertForbidden();
        foreach (['retry', 'suspend', 'restore', 'terminate', 'plan'] as $action) {
            $this->post(route("admin.services.{$action}", $service))->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_the_list_filters_by_status_and_attention(): void
    {
        $active = $this->service();
        $failed = $this->service(['status' => ServiceStatus::Failed]);
        $this->item($failed);
        // None of these waits for the staff.
        $this->item($active, ['fulfilled_at' => now()]);
        $this->item($active, ['error' => null]);
        $this->item($active, [], OrderStatus::Cancelled);
        $closed = $this->service(['status' => ServiceStatus::Terminated]);
        $this->item($closed);
        $pending = $this->service(['status' => ServiceStatus::Pending]);
        $suspended = $this->service(['status' => ServiceStatus::Suspended]);

        $this->actingAs($this->admin);
        $expected = [
            '' => [$suspended, $pending, $closed, $failed, $active], 'attention' => [$failed], 'active' => [$active], 'failed' => [$failed],
            'terminated' => [$closed], 'pending' => [$pending], 'suspended' => [$suspended],
        ];
        foreach ($expected as $filter => $services) {
            $this->get(route('admin.services.index', ['filter' => $filter]))->assertInertia(fn (Assert $page) => $page
                ->component('admin/services/Index')
                ->where('list.filter', $filter)
                ->where('counts.attention', 1)->where('counts.', 5)->where('counts.active', 1)
                ->where('services.data', fn (Collection $rows) => $rows->pluck('id')->all() === array_map(fn (Service $service) => $service->id, $services)
                    && $rows->every(fn (array $row) => $row['needs_attention'] === ($row['id'] === $failed->id))));
        }
    }

    public function test_search_finds_customers_and_plans_and_escapes_wildcards(): void
    {
        $karim = User::factory()->create(['name' => 'Karim Uddin', 'email' => 'karim@shop.test']);
        $this->service(['plan_name' => 'Gold 100%'], $karim);
        $this->service();
        $this->actingAs($this->admin);

        // SQLite has no default escape character, so a "%" search cannot find its row in these tests.
        foreach (['Karim' => 1, '@shop.test' => 1, 'Gold' => 1, 'nobody' => 0, 'K%m' => 0, '_arim' => 0] as $search => $count) {
            $this->get(route('admin.services.index', ['search' => $search]))
                ->assertInertia(fn (Assert $page) => $page->has('services.data', $count));
        }
        $this->get(route('admin.services.index', ['search' => 'Karim']))->assertInertia(fn (Assert $page) => $page
            ->where('services.data.0.customer', ['name' => 'Karim Uddin', 'email' => 'karim@shop.test'])
            ->where('services.data.0.server', Server::query()->value('name')));
    }

    public function test_the_list_does_not_query_for_each_row(): void
    {
        $this->actingAs($this->admin);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('admin.services.index'))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->service();
        $count();
        $one = $count();
        foreach (range(1, 4) as $i) {
            $this->service([], User::factory()->create());
        }

        $this->assertSame($one, $count());
    }

    public function test_show_has_the_problem_the_invoices_and_the_history(): void
    {
        $invoice = $this->invoice();
        $service = $this->service(['status' => ServiceStatus::Failed]);
        $invoice->order?->update(['status' => OrderStatus::Paid]);
        $invoice->order?->items()->update(['service_id' => $service->id, 'error' => 'The email is taken.']);
        $service->events()->create(['action' => 'failed', 'note' => 'The email is taken.']);
        $service->events()->create(['action' => 'suspended', 'user_id' => $this->admin->id]);

        $this->actingAs($this->admin)->get(route('admin.services.show', $service))->assertInertia(fn (Assert $page) => $page
            ->component('admin/services/Show')
            ->where('service.external_id', $service->external_id)
            ->where('server', ['id' => $service->server_id, 'name' => $service->server?->name])
            ->has('problems', 1)->where('problems.0.error', 'The email is taken.')
            ->has('invoices', 1)->where('invoices.0.id', $invoice->id)
            ->where('events.0.by', $this->admin->name)
            ->where('events.1.by', 'System')
            ->where('can', ['login' => false, 'suspend' => false, 'restore' => false, 'terminate' => true, 'change_plan' => false, 'change_owner' => false, 'move' => false]));
    }

    /** @return array<string, array{ServiceStatus, list<string>}> */
    public static function possibleActions(): array
    {
        return [
            'pending' => [ServiceStatus::Pending, []],
            'failed' => [ServiceStatus::Failed, ['terminate']],
            'active' => [ServiceStatus::Active, ['login', 'suspend', 'terminate', 'change_plan', 'change_owner', 'move']],
            'suspended' => [ServiceStatus::Suspended, ['restore', 'terminate', 'change_plan']],
            'terminated' => [ServiceStatus::Terminated, []],
        ];
    }

    /** @param list<string> $actions */
    #[DataProvider('possibleActions')]
    public function test_only_possible_actions_are_offered(ServiceStatus $status, array $actions): void
    {
        $this->actingAs($this->admin)->get(route('admin.services.show', $this->service(['status' => $status])))
            ->assertInertia(fn (Assert $page) => $page->where('can', fn (Collection $can) => $can->filter()->keys()->all() === $actions));
    }

    public function test_an_admin_opens_the_panel_of_a_customer(): void
    {
        $service = $this->service(['status' => ServiceStatus::Active]);
        $url = $service->server?->url;
        Http::fake([$url.'/api/whmcs/v1/sso' => Http::response(['ok' => true, 'url' => $url.'/sso/abc'])]);

        $this->actingAs($this->admin)->post(route('admin.services.login', $service), [], ['X-Inertia' => 'true'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', $url.'/sso/abc');
        $this->assertSame(1, ActivityLog::query()->where('action', 'admin.services.login')->count());
        $this->actingAs($this->client)->post(route('admin.services.login', $service))->assertForbidden();
    }

    public function test_retry_queues_only_what_did_not_work(): void
    {
        $service = $this->service(['status' => ServiceStatus::Failed]);
        $item = $this->item($service);
        $this->item($service, ['fulfilled_at' => now()]);
        $unpaid = $this->item($service, [], OrderStatus::Pending);

        $this->actingAs($this->admin)->post(route('admin.services.retry', $service))
            ->assertRedirect(route('admin.services.show', $service))->assertInertiaFlash('toast.type', 'success');

        $this->assertNull($item->refresh()->error);
        $this->assertNotNull($unpaid->refresh()->error);
        $this->assertSame(ServiceStatus::Pending, $service->refresh()->status);
        Queue::assertPushed(FulfilOrderItem::class, 1);
        Queue::assertPushed(FulfilOrderItem::class, fn (FulfilOrderItem $job) => $job->item->is($item));
    }

    public function test_retry_of_an_upgrade_keeps_the_service_active(): void
    {
        $service = $this->service();
        $this->item($service, ['kind' => 'upgrade']);

        $this->actingAs($this->admin)->post(route('admin.services.retry', $service));

        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);
        Queue::assertPushed(FulfilOrderItem::class, 1);
    }

    public function test_retry_does_nothing_for_a_terminated_service(): void
    {
        $service = $this->service(['status' => ServiceStatus::Terminated]);
        $item = $this->item($service);

        $this->actingAs($this->admin)->post(route('admin.services.retry', $service))->assertInertiaFlash('toast.type', 'info');

        $this->assertNotNull($item->refresh()->error);
        $this->assertSame(ServiceStatus::Terminated, $service->refresh()->status);
        Queue::assertNotPushed(FulfilOrderItem::class);
    }

    public function test_suspend(): void
    {
        $this->fakePanel('suspend', 'suspended');
        $service = $this->service();
        $this->actingAs($this->admin);

        $this->post(route('admin.services.suspend', $service), ['reason' => str_repeat('a', 256)])->assertSessionHasErrors('reason');
        Http::assertNothingSent();

        $this->post(route('admin.services.suspend', $service), ['reason' => 'Spam'])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.services.show', $service))->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(ServiceStatus::Suspended, $service->refresh()->status);
        $this->assertSame('Spam', $service->suspend_reason);
        $this->assertDatabaseHas('service_events', ['service_id' => $service->id, 'action' => 'suspended', 'user_id' => $this->admin->id]);
    }

    public function test_restore(): void
    {
        $this->fakePanel('unsuspend', 'active');
        $service = $this->service(['status' => ServiceStatus::Terminated, 'delete_after' => now()->addDays(3)]);

        $this->actingAs($this->admin)->post(route('admin.services.restore', $service))
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.services.show', $service));
        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);
        $this->assertNull($service->delete_after);
    }

    public function test_terminate(): void
    {
        $this->fakePanel('terminate', 'terminated', now()->addDays(30)->toIso8601String());
        $service = $this->service();

        $this->actingAs($this->admin)->post(route('admin.services.terminate', $service), ['note' => 'Asked by phone'])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.services.show', $service));
        $this->assertSame(ServiceStatus::Terminated, $service->refresh()->status);
        $this->assertTrue($service->canBeRestored());
        $this->assertDatabaseHas('service_events', ['action' => 'terminated', 'note' => 'Asked by phone', 'user_id' => $this->admin->id]);
    }

    public function test_change_plan(): void
    {
        $this->fakePanel('change-plan', 'active');
        $service = $this->service();
        $plan = $this->biggerPlan();
        $this->actingAs($this->admin);

        $this->get(route('admin.services.show', $service))
            ->assertInertia(fn (Assert $page) => $page->where('plans', [['id' => $plan->id, 'name' => 'Pro', 'amount' => 200000]]));
        $this->post(route('admin.services.plan', $service), ['plan_id' => $plan->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.services.show', $service));

        $this->assertSame([$plan->id, 'Pro', 200000], [$service->refresh()->plan_id, $service->plan_name, $service->amount]);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_plans_the_service_cannot_have_are_refused(): void
    {
        $service = $this->service();
        $elsewhere = $this->biggerPlan();
        $elsewhere->servers()->sync([$this->addServer()->id]);
        $noPackage = $this->biggerPlan('gone');
        $noPrice = $this->biggerPlan();
        $noPrice->prices()->update(['cycle' => 'annually']);
        $this->actingAs($this->admin);

        $this->get(route('admin.services.show', $service))->assertInertia(fn (Assert $page) => $page->has('plans', 0));
        foreach ([$elsewhere->id, $noPackage->id, $noPrice->id, $this->plan->id, 9999, null] as $id) {
            $this->post(route('admin.services.plan', $service), ['plan_id' => $id])->assertSessionHasErrors('plan_id');
        }
        $this->assertSame($this->plan->id, $service->refresh()->plan_id);
        Http::assertNothingSent();
    }

    public function test_a_dpanel_failure_changes_nothing_and_is_shown(): void
    {
        Http::fake(['*/api/whmcs/v1/account/*' => Http::response(['ok' => false, 'message' => 'The panel is busy.'], 503)]);
        $plan = $this->biggerPlan();
        $this->actingAs($this->admin);

        foreach (['suspend' => ServiceStatus::Active, 'restore' => ServiceStatus::Suspended, 'terminate' => ServiceStatus::Active, 'plan' => ServiceStatus::Active] as $action => $status) {
            $service = $this->service(['status' => $status]);
            $this->post(route("admin.services.{$action}", $service), ['plan_id' => $plan->id])
                ->assertSessionHasErrors(['service' => 'The panel is busy.']);
            $this->assertSame($status, $service->refresh()->status);
            $this->assertSame('Basic', $service->plan_name);
        }
        $this->assertDatabaseCount('service_events', 0);
    }

    public function test_an_action_that_is_not_possible_is_an_error(): void
    {
        $service = $this->service(['status' => ServiceStatus::Pending]);
        $plan = $this->biggerPlan();
        $this->actingAs($this->admin);

        foreach (['suspend', 'restore', 'terminate', 'plan'] as $action) {
            $this->post(route("admin.services.{$action}", $service), ['plan_id' => $plan->id])->assertSessionHasErrors('service');
        }
        Http::assertNothingSent();
    }
}
