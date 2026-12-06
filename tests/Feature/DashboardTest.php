<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_a_new_customer_has_nothing_yet(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->component('Dashboard')->has('invoices', 0)->where('unpaid_count', 0)->has('services', 0)->where('staff', null));
    }

    public function test_customers_see_what_they_still_have_to_pay(): void
    {
        $user = User::factory()->create();
        $later = $this->invoice($user, now()->addWeek());
        $this->pay($later, 'completed', 30000);
        $this->pay($later, 'failed', 70000);
        $overdue = $this->invoice($user, now()->subDay());
        $this->pay($overdue, 'review', 100000);
        $this->invoice($user, now()->subDay(), InvoiceStatus::Paid);
        $this->invoice($user, now()->subDay(), InvoiceStatus::Cancelled);

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->has('invoices', 2)->where('unpaid_count', 2)
            ->where('invoices.0.id', $overdue->id)->where('invoices.0.balance', 100000)->where('invoices.0.in_review', true)
            ->where('invoices.1.id', $later->id)->where('invoices.1.balance', 70000)->where('invoices.1.in_review', false));
    }

    public function test_customers_see_their_five_latest_services_that_still_exist(): void
    {
        $user = User::factory()->create();
        $this->service($user, 'Oldest');
        foreach (range(1, 5) as $number) {
            $this->service($user, "Plan {$number}");
        }
        $this->service($user, 'Closed', 'terminated');

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->has('services', 5)->where('services.0.plan_name', 'Plan 5')->where('services.4.plan_name', 'Plan 1'));
    }

    public function test_customers_never_see_the_data_of_others_or_staff_numbers(): void
    {
        $other = User::factory()->create();
        $this->pay($this->invoice($other, now()->subDay()), 'review', 100000);
        $this->service($other, 'Not yours');
        Server::factory()->create()->forceFill(['status' => 'down'])->save();

        foreach (['client', 'staff'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(fn ($page) => $page
                ->has('invoices', 0)->where('unpaid_count', 0)->has('services', 0)->where('staff', null));
        }
    }

    public function test_admins_see_what_needs_attention_but_not_the_invoices_of_others_as_their_own(): void
    {
        $client = User::factory()->create();
        $review = $this->invoice($client, now()->addWeek());
        $this->pay($review, 'review', 50000);
        $this->pay($review, 'review', 50000);
        foreach ([1, 2] as $days) {
            $this->invoice($client, now()->subDays($days));
        }
        $this->invoice($client, now()->subDay(), InvoiceStatus::Paid);

        $this->orderItem($client, 'paid', ['error' => 'No room.']);
        $this->orderItem($client, 'paid', ['error' => 'No room.', 'fulfilled_at' => now()]);
        $this->orderItem($client, 'paid', []);
        $this->orderItem($client, 'cancelled', ['error' => 'No room.']);
        $this->orderItem($client, 'paid', ['error' => 'No room.', 'service_id' => $this->service($client, 'Closed', 'terminated')->id]);

        foreach (['down', 'degraded', 'up', 'unknown'] as $status) {
            Server::factory()->create()->forceFill(['status' => $status])->save();
        }
        Server::factory()->create(['is_active' => false])->forceFill(['status' => 'down'])->save();

        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('staff', ['review' => 1, 'attention' => 1, 'overdue' => 2, 'servers' => 2, 'domains' => 0, 'terminate' => 0])
            ->has('invoices', 0)->has('services', 0));
    }

    private function invoice(User $user, CarbonInterface $due, InvoiceStatus $status = InvoiceStatus::Unpaid): Invoice
    {
        return $user->invoices()->create([
            'number' => Str::random(10), 'status' => $status, 'currency' => 'BDT',
            'subtotal' => 100000, 'total' => 100000, 'seller' => [], 'client' => [], 'due_at' => $due,
        ]);
    }

    private function pay(Invoice $invoice, string $status, int $amount): void
    {
        $invoice->payments()->create(['gateway' => 'manual', 'reference' => Str::random(20), 'status' => $status, 'currency' => 'BDT', 'amount' => $amount]);
    }

    private function service(User $user, string $plan, string $status = 'active'): Service
    {
        return $user->services()->create([
            'external_id' => Str::uuid()->toString(), 'plan_name' => $plan, 'package_slug' => 'starter',
            'cycle' => 'monthly', 'currency' => 'BDT', 'amount' => 100000, 'status' => $status,
        ]);
    }

    /** @param array<string, mixed> $values */
    private function orderItem(User $user, string $orderStatus, array $values): void
    {
        $user->orders()->create(['status' => $orderStatus, 'currency' => 'BDT', 'total' => 100000])
            ->items()->create($values + ['service_id' => $this->service($user, 'Basic')->id, 'plan_name' => 'Basic', 'package_slug' => 'starter', 'cycle' => 'monthly', 'amount' => 100000]);
    }
}
