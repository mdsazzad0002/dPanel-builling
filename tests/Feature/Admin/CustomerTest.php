<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.require_staff_2fa' => false]);
        $this->admin = User::factory()->admin()->create();
        $this->client = User::factory()->create(['name' => 'Karim Uddin']);
    }

    private function open(User $customer): TestResponse
    {
        $link = $this->actingAs($this->admin)->post(route('admin.customers.login', $customer))->headers->get('Location');

        return $this->get((string) $link);
    }

    public function test_the_list_and_the_page_of_a_customer(): void
    {
        $this->client->profile()->create(['company' => 'Karim Ltd', 'phone' => '+8801700000000', 'address' => 'x', 'city' => 'Dhaka', 'country' => 'BD']);
        $this->actingAs($this->admin)->get(route('admin.customers.index', ['search' => 'karim ltd']))->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 1)->where('customers.data.0.id', $this->client->id)->where('counts', ['' => 2, 'admin' => 1, 'staff' => 0, 'client' => 1]));
        $this->get(route('admin.customers.show', $this->client))->assertInertia(fn (Assert $page) => $page->where('profile.company', 'Karim Ltd'));

        $this->actingAs($this->client)->get(route('admin.customers.index'))->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->get(route('admin.customers.show', $this->client))->assertForbidden();
    }

    public function test_an_admin_opens_the_account_of_a_customer_and_comes_back(): void
    {
        $this->open($this->client)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->client);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('auth.is_impersonated', true));
        $this->get(route('admin.customers.index'))->assertForbidden();

        $this->post(route('login.back'))->assertRedirect(route('admin.customers.show', $this->client));
        $this->assertAuthenticatedAs($this->admin);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('auth.is_impersonated', false));
        $this->post(route('login.back'))->assertNotFound();

        $log = ActivityLog::query()->where('action', 'login.as')->firstOrFail();
        $this->assertSame([$this->client->id, $this->admin->id], [$log->user_id, $log->impersonator_id]);
        $this->assertFalse(ActivityLog::query()->where('action', 'login')->exists());
    }

    public function test_the_token_works_once_and_only_for_the_admin_who_asked(): void
    {
        $link = (string) $this->actingAs($this->admin)->post(route('admin.customers.login', $this->client))->headers->get('Location');
        $this->actingAs(User::factory()->admin()->create())->get($link)->assertNotFound();
        $this->actingAs($this->admin)->get($link)->assertNotFound();

        $link = (string) $this->post(route('admin.customers.login', $this->client))->headers->get('Location');
        $this->travel(2)->minutes();
        $this->get($link)->assertNotFound();
        $this->post(route('admin.customers.login', User::factory()->staff()->create()))->assertSessionHasErrors('login');
        $this->actingAs($this->client)->post(route('admin.customers.login', $this->admin))->assertForbidden();
    }

    public function test_an_admin_in_an_account_cannot_change_the_login_and_leaves_a_trace(): void
    {
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
        $this->open($this->client);
        $this->assertNull(session('auth.password_confirmed_at'));

        $this->patch(route('profile.update'), ['name' => 'Eve', 'email' => 'eve@example.com'])->assertStatus(303);
        $this->put(route('user-password.update'), ['password' => 'new-password', 'password_confirmation' => 'new-password'])->assertStatus(303);
        $this->assertSame('Karim Uddin', $this->client->refresh()->name);

        $this->post(route('tickets.store'), ['subject' => 'a', 'message' => 'b'])->assertSessionHasNoErrors();
        $log = ActivityLog::query()->where('action', 'tickets.store')->firstOrFail();
        $this->assertSame([$this->client->id, $this->admin->id], [$log->user_id, $log->impersonator_id]);
    }

    public function test_roles(): void
    {
        $this->actingAs($this->admin);
        $this->put(route('admin.customers.role', $this->client), ['role' => 'admin'])->assertSessionHasErrors('role');
        $this->put(route('admin.customers.role', $this->admin), ['role' => 'client'])->assertSessionHasErrors('role');
        $this->put(route('admin.customers.role', $this->client), ['role' => 'staff'])->assertSessionHasNoErrors();
        $this->assertSame(UserRole::Staff, $this->client->refresh()->role);
    }

    public function test_changes_and_logins_are_written_down_but_not_what_was_refused(): void
    {
        $this->post(route('login.store'), ['email' => $this->admin->email, 'password' => 'wrong']);
        $this->post(route('login.store'), ['email' => $this->admin->email, 'password' => 'password']);
        $this->put(route('admin.customers.role', $this->client), ['role' => 'king']);
        $this->put(route('admin.customers.role', $this->client), ['role' => 'staff']);

        $this->assertSame(['login.failed', 'login', 'admin.customers.role'], ActivityLog::query()->orderBy('id')->pluck('action')->all());
        $this->get(route('admin.activity.index', ['filter' => 'changes']))->assertInertia(fn (Assert $page) => $page
            ->has('logs.data', 1)->where('logs.data.0.subject', "customer #{$this->client->id} Karim Uddin")->where('logs.data.0.ip', '127.0.0.1'));
        $this->actingAs($this->client)->get(route('admin.activity.index'))->assertForbidden();

        $this->travel(366)->days();
        $this->artisan('model:prune', ['--model' => [ActivityLog::class]]);
        $this->assertSame(0, ActivityLog::query()->count());
    }
}
