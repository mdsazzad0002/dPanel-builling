<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\RefundTo;
use App\Enums\ServiceStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Money that really came in and went out in a year. Credit is neither: it was
 * counted when the customer paid. Currencies are never added together.
 */
class IncomeReport
{
    /** @return list<array{currency: string, total: int, refunded: int, months: list<int>}> months without what went back in them */
    public function months(int $year): array
    {
        $in = $this->byMonth($this->payments($year)->toBase()
            ->selectRaw('currency, substr(cast(paid_at as char(20)), 1, 7) as month, sum(amount) as total'));
        $out = $this->byMonth($this->refunds($year)->toBase()->join('payments', 'payments.id', '=', 'refunds.payment_id')
            ->selectRaw('payments.currency as currency, substr(cast(completed_at as char(20)), 1, 7) as month, sum(refunds.amount) as total'));

        $report = [];
        foreach (array_unique([...array_keys($in), ...array_keys($out)]) as $currency) {
            $months = [];
            for ($month = 1; $month <= 12; $month++) {
                $key = sprintf('%04d-%02d', $year, $month);
                $months[] = ($in[$currency][$key] ?? 0) - ($out[$currency][$key] ?? 0);
            }
            $report[] = ['currency' => (string) $currency, 'total' => array_sum($months), 'refunded' => array_sum($out[$currency] ?? []), 'months' => $months];
        }
        usort($report, fn (array $a, array $b) => $a['currency'] <=> $b['currency']);

        return $report;
    }

    /** @return list<array{currency: string, name: string, rate: int, net: int, tax: int}> of invoices paid in that year and not refunded in full */
    public function taxes(int $year): array
    {
        return array_values(Invoice::query()->where('status', InvoiceStatus::Paid)->whereBetween('paid_at', $this->range($year))->where('tax', '>', 0)->toBase()
            ->selectRaw('currency, tax_name, tax_rate, sum(total - tax) as net, sum(tax) as tax')->groupBy('currency', 'tax_name', 'tax_rate')
            ->orderBy('currency')->orderBy('tax_name')->orderBy('tax_rate')->get()
            ->map(fn (object $row) => ['currency' => $row->currency, 'name' => (string) $row->tax_name, 'rate' => (int) $row->tax_rate, 'net' => (int) $row->net, 'tax' => (int) $row->tax])->all());
    }

    /** @return array<string, int> by currency: what the active hosting brings in a month, without tax */
    public function recurring(): array
    {
        $totals = [];
        foreach (Service::query()->where('status', ServiceStatus::Active)->selectRaw('currency, cycle, sum(amount) as amount')->groupBy('currency', 'cycle')->get() as $row) {
            $totals[$row->currency->value] = ($totals[$row->currency->value] ?? 0) + intdiv($row->amount, $row->cycle->months());
        }
        ksort($totals);

        return $totals;
    }

    /** @return Generator<int, list<string>> date, kind, invoice, customer, email, way, transaction, currency, amount */
    public function rows(int $year): Generator
    {
        foreach ($this->payments($year)->with('invoice')->lazyById() as $payment) {
            yield $this->row($payment, $payment->paid_at, 'Payment', $payment->gateway, $payment->transaction_id, $payment->amount);
        }
        foreach ($this->refunds($year)->with('payment.invoice')->lazyById() as $refund) {
            yield $this->row($refund->payment, $refund->completed_at, 'Refund', $refund->to === RefundTo::Gateway ? $refund->payment->gateway : 'manual', $refund->external_id, -$refund->amount);
        }
    }

    /** @return list<string> */
    private function row(Payment $payment, ?CarbonImmutable $date, string $kind, string $way, ?string $transaction, int $amount): array
    {
        $client = $payment->invoice->client;

        return [
            (string) $date?->toDateString(), $kind, $payment->invoice->number, (string) ($client['name'] ?? ''), (string) ($client['email'] ?? ''),
            $way, (string) $transaction, $payment->currency->value, ($amount < 0 ? '-' : '').number_format(abs($amount) / 100, 2, '.', ''),
        ];
    }

    /** @return Builder<Payment> */
    private function payments(int $year): Builder
    {
        return Payment::query()->where('status', PaymentStatus::Completed)->where('gateway', '!=', PaymentRecorder::CREDIT)->whereBetween('paid_at', $this->range($year));
    }

    /** @return Builder<Refund> */
    private function refunds(int $year): Builder
    {
        return Refund::query()->where('refunds.status', RefundStatus::Completed)->where('to', '!=', RefundTo::Credit)->whereBetween('completed_at', $this->range($year));
    }

    /** @return array<string, array<string, int>> by currency and month, such as 2026-12 */
    private function byMonth(QueryBuilder $query): array
    {
        $totals = [];
        foreach ($query->groupBy('currency', 'month')->get() as $row) {
            $totals[$row->currency][$row->month] = (int) $row->total;
        }

        return $totals;
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function range(int $year): array
    {
        $start = CarbonImmutable::create($year) ?? CarbonImmutable::now()->startOfYear();

        return [$start, $start->endOfYear()];
    }
}
