<?php

namespace App\Concerns;

use App\Models\Invoice;
use App\Services\Billing\InvoicePdf;
use Illuminate\Http\Response;

trait PresentsInvoices
{
    /** @return array<string, mixed> */
    protected function invoiceRow(Invoice $invoice): array
    {
        return [
            ...$invoice->only(['id', 'number', 'status', 'currency', 'total']),
            'created_at' => $invoice->created_at->toIso8601String(),
            'due_at' => $invoice->due_at?->toIso8601String(),
            'paid_at' => $invoice->paid_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    protected function invoiceDetails(Invoice $invoice): array
    {
        return [
            ...$this->invoiceRow($invoice),
            ...$invoice->only(['subtotal', 'discount', 'tax_name', 'tax_rate', 'tax', 'seller', 'client']),
            'balance' => $invoice->balance(),
            'items' => $invoice->items->map->only(['id', 'description', 'amount']),
        ];
    }

    /** A PDF file, or with ?print=1 a page that the browser prints. */
    protected function pdfResponse(Invoice $invoice, InvoicePdf $pdf): Response
    {
        if (request()->boolean('print')) {
            return response($pdf->html($invoice, print: true), 200, ['Cache-Control' => 'private, no-store']);
        }
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '-', $invoice->number);

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$name}.pdf\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
