<?php

namespace Tests\Feature\Support;

use App\Enums\ServiceStatus;
use App\Enums\TicketStatus;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketAnswered;
use App\Notifications\TicketNeedsAnswer;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Billing\BillingTestCase;

class TicketTest extends BillingTestCase
{
    private function ticket(?User $user = null, string $subject = 'Mail does not work'): Ticket
    {
        $this->actingAs($user ?? $this->client)->post(route('tickets.store'), ['subject' => $subject, 'message' => "Hello\nHelp"])->assertSessionHasNoErrors();

        return Ticket::query()->latest('id')->firstOrFail();
    }

    private function service(User $user): Service
    {
        $service = new Service(['status' => ServiceStatus::Active, 'plan_name' => 'Basic', 'package_slug' => 'starter', 'cycle' => 'monthly', 'currency' => 'BDT', 'amount' => 100000, 'external_id' => fake()->uuid()]);
        $service->user_id = $user->id;
        $service->save();

        return $service;
    }

    public function test_a_ticket_goes_back_and_forth(): void
    {
        $ticket = $this->ticket();
        $this->assertSame(TicketStatus::Open, $ticket->status);
        Notification::assertSentToTimes($this->admin, TicketNeedsAnswer::class, 1);

        $this->actingAs($this->admin)->post(route('admin.tickets.reply', $ticket), ['message' => 'Try again'])->assertRedirect(route('admin.tickets.show', $ticket));
        $ticket->refresh();
        $this->assertSame([TicketStatus::Answered, $this->admin->id], [$ticket->status, $ticket->assigned_to]);
        Notification::assertSentToTimes($this->client, TicketAnswered::class, 1);

        $this->actingAs($this->client)->get(route('tickets.show', $ticket))->assertInertia(fn (Assert $page) => $page
            ->has('replies', 2)->where('replies.0.message', "Hello\nHelp")->where('replies.1.is_staff', true)->where('answered_tickets', 1)->where('open_tickets', null));
        $this->post(route('tickets.close', $ticket));
        $this->assertSame(TicketStatus::Closed, $ticket->refresh()->status);
        $this->post(route('tickets.reply', $ticket), ['message' => 'It came back']);
        $this->assertSame(TicketStatus::Open, $ticket->refresh()->status);

        $this->actingAs($this->admin)->post(route('admin.tickets.reply', $ticket), ['message' => 'Done', 'close' => '1']);
        $this->assertSame(TicketStatus::Closed, $ticket->refresh()->status);
    }

    public function test_customers_see_only_their_own_tickets(): void
    {
        $other = User::factory()->create();
        $ticket = $this->ticket($other);
        $this->actingAs($this->client);

        $this->get(route('tickets.show', $ticket))->assertNotFound();
        $this->post(route('tickets.reply', $ticket), ['message' => 'x'])->assertNotFound();
        $this->post(route('tickets.close', $ticket))->assertNotFound();
        $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page->has('tickets.data', 0));
        $this->get(route('admin.tickets.index'))->assertForbidden();
        $this->post(route('admin.tickets.reply', $ticket), ['message' => 'x'])->assertForbidden();
        $this->post(route('tickets.store'), ['subject' => 'a', 'message' => 'b', 'service_id' => $this->service($other)->id])->assertSessionHasErrors('service_id');
    }

    public function test_a_ticket_can_be_about_hosting_until_it_belongs_to_someone_else(): void
    {
        $service = $this->service($this->client);
        $this->actingAs($this->client)->post(route('tickets.store'), ['subject' => 'a', 'message' => 'b', 'service_id' => $service->id])->assertSessionHasNoErrors();
        $ticket = Ticket::query()->firstOrFail();
        $this->get(route('tickets.show', $ticket))->assertInertia(fn (Assert $page) => $page->where('service.id', $service->id));

        $service->user_id = User::factory()->create()->id;
        $service->save();
        $this->get(route('tickets.show', $ticket))->assertInertia(fn (Assert $page) => $page->where('service', null));
    }

    public function test_staff_answer_tickets_and_open_nothing_else(): void
    {
        $staff = User::factory()->staff()->create();
        $ticket = $this->ticket();
        $this->actingAs($staff)->get(route('admin.tickets.show', $ticket))->assertOk()->assertInertia(fn (Assert $page) => $page->where('open_tickets', 1)->where('staff_todo', null));
        $this->get(route('admin.invoices.index'))->assertForbidden();

        $this->put(route('admin.tickets.assign', $ticket), ['assigned_to' => $this->client->id])->assertSessionHasErrors('assigned_to');
        $this->put(route('admin.tickets.assign', $ticket), ['assigned_to' => $staff->id])->assertSessionHasNoErrors();
        $this->actingAs($this->client)->post(route('tickets.reply', $ticket), ['message' => 'And?']);
        Notification::assertSentToTimes($staff, TicketNeedsAnswer::class, 1);
        Notification::assertSentToTimes($this->admin, TicketNeedsAnswer::class, 1);
    }

    public function test_the_longest_wait_comes_first(): void
    {
        $old = $this->ticket(subject: 'old');
        $new = $this->ticket(subject: 'new');
        $answered = $this->ticket(subject: 'answered');
        $old->update(['last_reply_at' => now()->subDay()]);
        $answered->update(['status' => TicketStatus::Answered, 'last_reply_at' => now()->addMinute()]);

        $subjects = fn (array $query) => array_column($this->actingAs($this->admin)->get(route('admin.tickets.index', $query))->inertiaProps('tickets.data'), 'subject');
        $this->assertSame(['old', 'new', 'answered'], $subjects([]));
        $this->assertSame(['answered'], $subjects(['filter' => 'answered']));
        $this->assertSame(['new'], $subjects(['search' => 'new']));
        $this->assertSame([], $subjects(['filter' => 'mine']));
    }
}
