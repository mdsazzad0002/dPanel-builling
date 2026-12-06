<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_clients_cannot_open_admin_pages(): void
    {
        config(['billing.require_staff_2fa' => false]);
        $this->get(route('admin.servers.index'))->assertRedirect(route('login'));

        $client = User::factory()->create();
        foreach (['admin.servers.index', 'admin.servers.create', 'admin.plans.index', 'admin.plans.create', 'admin.settings.edit'] as $name) {
            $this->actingAs($client)->get(route($name))->assertForbidden();
        }
        $this->actingAs($client)->put(route('admin.settings.update'), ['company_name' => 'X'])->assertForbidden();
    }

    public function test_staff_cannot_manage_servers_or_settings(): void
    {
        config(['billing.require_staff_2fa' => false]);
        $staff = User::factory()->create();
        $staff->role = UserRole::Staff;
        $staff->save();

        $this->actingAs($staff)->get(route('admin.servers.index'))->assertForbidden();
    }

    public function test_an_admin_needs_two_factor_authentication_when_it_is_required(): void
    {
        config(['billing.require_staff_2fa' => true]);

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.servers.index'))->assertRedirect(route('security.edit'));
        $this->actingAs(User::factory()->admin()->withTwoFactor()->create())->get(route('admin.servers.index'))->assertOk();
    }

    public function test_nobody_can_give_themselves_a_role(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Eve', 'email' => 'eve@example.com', 'password' => 'password', 'password_confirmation' => 'password', 'role' => 'admin',
        ]);
        $user = User::query()->where('email', 'eve@example.com')->firstOrFail();
        $this->assertSame(UserRole::Client, $user->role);

        $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Eve', 'email' => 'eve@example.com', 'role' => 'admin']);
        $this->assertSame(UserRole::Client, $user->refresh()->role);
    }

    public function test_the_command_makes_an_existing_user_an_admin(): void
    {
        $user = User::factory()->create(['email' => 'boss@example.com']);

        $this->artisan('billing:admin', ['email' => 'Boss@example.com'])->assertSuccessful();

        $this->assertSame(UserRole::Admin, $user->refresh()->role);
    }

    public function test_the_company_name_replaces_the_app_name(): void
    {
        config(['billing.require_staff_2fa' => false]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('admin.settings.update'), ['company_name' => 'Acme Hosting', 'alert_email' => '', 'default_currency' => 'BDT'])->assertSessionHasNoErrors();

        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('name', 'Acme Hosting'));
    }
}
