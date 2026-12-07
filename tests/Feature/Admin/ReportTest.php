<?php

namespace Tests\Feature\Admin;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\RefundTo;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Billing\BillingTestCase;

class ReportTest extends BillingTestCase
{
    private int $number = 0;

    private function payment(string $day, int $amount, string $currency = 'BDT', string $gateway = 'manual', string $name = 'Karim'): Payment
    {
        $this->number++;
        $invoice = $this->client->invoices()->create([
            'number' => "INV-{$this->number}", 'status' => InvoiceStatus::Paid, 'paid_at' => $day, 'currency' => $currency, 'subtotal' => $amount - 1500, 'total' => $amount,
            'tax_name' => 'VAT', 'tax_rate' => 1500, 'tax' => 1500, 'seller' => [], 'client' => ['name' => $name, 'email' => 'k@example.com'],
        ]);

        return $invoice->payments()->create(['gateway' => $gateway, 'reference' => "r{$this->number}", 'transaction_id' => "T{$this->number}", 'status' => PaymentStatus::Completed, 'currency' => $currency, 'amount' => $amount, 'paid_at' => $day]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00'));
        $this->payment('2025-12-31 23:59:59', 5000);
        $paid = $this->payment('2026-01-01 00:00:00', 11500, name: '=1+1');
        $this->payment('2026-12-01', 20000);
        $this->payment('2026-12-01', 900, 'USD');
        $this->payment('2026-12-02', 7000, gateway: 'credit');
        $paid->refunds()->create(['to' => RefundTo::Outside, 'status' => RefundStatus::Completed, 'amount' => 500, 'reference' => 'a', 'completed_at' => '2026-02-01']);
        $paid->refunds()->create(['to' => RefundTo::Credit, 'status' => RefundStatus::Completed, 'amount' => 600, 'reference' => 'b', 'completed_at' => '2026-02-01']);
        $paid->refunds()->create(['to' => RefundTo::Gateway, 'status' => RefundStatus::Failed, 'amount' => 700, 'reference' => 'c']);
    }

    public function test_income_is_money_that_moved_by_month_and_currency(): void
    {
        $this->actingAs($this->admin)->get(route('admin.reports.show'))->assertInertia(fn (Assert $page) => $page
            ->where('year', 2026)->where('years', [2026, 2025])
            ->where('income.0', ['currency' => 'BDT', 'total' => 31000, 'refunded' => 500, 'months' => [11500, -500, 0, 0, 0, 0, 0, 0, 0, 0, 0, 20000]])
            ->where('income.1.total', 900)
            ->where('taxes.0', ['currency' => 'BDT', 'name' => 'VAT', 'rate' => 1500, 'net' => 34000, 'tax' => 4500]));
        $this->get(route('admin.reports.show', ['year' => '2025']))->assertInertia(fn (Assert $page) => $page->where('income.0.total', 5000));
        $this->get(route('admin.reports.show', ['year' => '1999']))->assertInertia(fn (Assert $page) => $page->where('year', 2026));
        $this->actingAs($this->client)->get(route('admin.reports.show'))->assertForbidden();
    }

    public function test_the_csv_has_every_payment_and_no_formulas(): void
    {
        $csv = $this->actingAs($this->admin)->get(route('admin.reports.export', ['year' => 2026]))->assertOk()->streamedContent();

        $this->assertStringContainsString("2026-01-01,Payment,INV-2,'=1+1,k@example.com,manual,T2,BDT,115.00", $csv);
        $this->assertStringContainsString('2026-02-01,Refund,INV-2', $csv);
        $this->assertStringContainsString('BDT,-5.00', $csv);
        $this->assertCount(5, explode("\n", trim($csv)));
    }
}
