<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\IncomeReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly IncomeReport $report) {}

    public function show(Request $request): Response
    {
        $year = $this->year($request);

        return Inertia::render('admin/reports/Show', [
            'year' => $year,
            'years' => range((int) now()->year, $this->firstYear()),
            'income' => $this->report->months($year),
            'taxes' => $this->report->taxes($year),
            'recurring' => $this->report->recurring(),
            'new' => [
                'customers' => User::query()->whereYear('created_at', $year)->count(),
                'services' => Service::query()->whereYear('created_at', $year)->count(),
                'active' => Service::query()->where('status', ServiceStatus::Active)->count(),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $year = $this->year($request);

        return response()->streamDownload(function () use ($year): void {
            $file = fopen('php://output', 'w') ?: abort(500);
            fputcsv($file, ['Date', 'Kind', 'Invoice', 'Customer', 'Email', 'Way', 'Transaction', 'Currency', 'Amount'], escape: '');
            foreach ($this->report->rows($year) as $row) {
                $amount = (string) array_pop($row);
                // A name such as "=cmd" must not run as a formula in a spreadsheet.
                fputcsv($file, [...array_map(fn (string $text) => preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'{$text}" : $text, $row), $amount], escape: '');
            }
            fclose($file);
        }, "payments-{$year}.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function year(Request $request): int
    {
        $year = $request->query('year');

        return is_string($year) && ctype_digit($year) && (int) $year >= $this->firstYear() && (int) $year <= now()->year ? (int) $year : (int) now()->year;
    }

    private function firstYear(): int
    {
        $first = Payment::query()->min('paid_at');

        return is_string($first) ? min((int) now()->year, (int) Date::parse($first)->year) : (int) now()->year;
    }
}
