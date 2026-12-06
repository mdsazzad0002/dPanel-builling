<?php

namespace Tests\Feature\Billing;

use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Support\Automation;
use Inertia\Testing\AssertableInertia as Assert;

class AutomationSettingTest extends BillingTestCase
{
    public function test_clients_cannot_open_the_pages(): void
    {
        $this->actingAs($this->client);

        $this->get(route('admin.automation.edit'))->assertForbidden();
        $this->put(route('admin.automation.update'))->assertForbidden();
        $this->get(route('admin.emails.index'))->assertForbidden();
        $this->get(route('admin.emails.edit', 'invoice_reminder'))->assertForbidden();
        $this->put(route('admin.emails.update', 'invoice_reminder'), ['subject' => 'x', 'body' => 'y'])->assertForbidden();
        $this->delete(route('admin.emails.destroy', 'invoice_reminder'))->assertForbidden();
        $this->assertSame(0, EmailTemplate::query()->count());
    }

    public function test_the_defaults_are_shown_and_can_be_changed(): void
    {
        $this->actingAs($this->admin)->get(route('admin.automation.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Automation')
            ->where('settings', ['renew_days' => 14, 'reminder_days' => '7, 1', 'auto_suspend' => true, 'suspend_days' => 3, 'terminate_days' => 30, 'domain_renew_days' => 30])
            ->where('ran_at', null)->where('to_terminate', 0));

        $this->put(route('admin.automation.update'), [
            'renew_days' => 10, 'reminder_days' => ' 1, 5,3 ', 'auto_suspend' => false, 'suspend_days' => 5, 'terminate_days' => 45, 'domain_renew_days' => 20,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.automation.edit'));

        $this->assertSame(10, Automation::renewDays());
        $this->assertSame([5, 3, 1], Automation::reminderDays());
        $this->assertNull(Automation::suspendDays());
        $this->assertSame(45, Automation::terminateDays());
        $this->assertSame(20, Automation::domainRenewDays());

        $this->put(route('admin.automation.update'), [
            'renew_days' => 10, 'reminder_days' => '', 'auto_suspend' => true, 'suspend_days' => 0, 'terminate_days' => 45, 'domain_renew_days' => 20,
        ])->assertSessionHasNoErrors();
        $this->assertSame([], Automation::reminderDays());
        $this->assertSame(0, Automation::suspendDays());
    }

    public function test_wrong_days_are_refused(): void
    {
        $valid = ['renew_days' => 14, 'reminder_days' => '7,1', 'auto_suspend' => true, 'suspend_days' => 3, 'terminate_days' => 30, 'domain_renew_days' => 30];
        $this->actingAs($this->admin);

        foreach ([
            'reminder_days' => ['seven', '7,7', '0', '61', '1,2,3,4,5,6'],
            'renew_days' => [0, 61],
            'terminate_days' => [3, 2],
        ] as $field => $values) {
            foreach ($values as $value) {
                $this->put(route('admin.automation.update'), [$field => $value] + $valid)->assertSessionHasErrors($field);
            }
        }
        $this->assertNull(Setting::read('renew_days'));
    }

    public function test_an_email_is_changed_and_reset(): void
    {
        $this->actingAs($this->admin)->get(route('admin.emails.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/emails/Index')->where('templates.0.key', 'invoice_created')->where('templates.0.is_changed', false));

        $this->put(route('admin.emails.update', 'invoice_reminder'), ['subject' => 'Pay {invoice_number}', 'body' => "Hi {name}\n\nYour {password}"])
            ->assertSessionHasErrors(['body' => 'This email does not know {password}.']);
        $this->put(route('admin.emails.update', 'invoice_reminder'), ['subject' => 'Pay {invoice_number}', 'body' => "Hi {name}\n\nDue {due_date}"])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.emails.edit', 'invoice_reminder'));
        $this->get(route('admin.emails.edit', 'invoice_reminder'))->assertInertia(fn (Assert $page) => $page
            ->component('admin/emails/Edit')->where('template.subject', 'Pay {invoice_number}')->where('template.is_changed', true)
            ->has('placeholders.due_date')->where('default.subject', 'Reminder: invoice {invoice_number} is due on {due_date}'));

        $this->delete(route('admin.emails.destroy', 'invoice_reminder'))->assertRedirect(route('admin.emails.edit', 'invoice_reminder'));
        $this->assertSame(0, EmailTemplate::query()->count());
    }

    public function test_an_unknown_email_does_not_exist(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('admin.emails.edit', 'nothing_here'))->assertNotFound();
        $this->put(route('admin.emails.update', 'nothing_here'), ['subject' => 'x', 'body' => 'y'])->assertNotFound();
        $this->assertSame(0, EmailTemplate::query()->count());
    }
}
