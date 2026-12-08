<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Setting;
use App\Support\Branding;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;

class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        // Nothing is loaded from outside and no PHP runs in the template.
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']));
        $pdf->setPaper('A4');
        $pdf->loadHtml($this->html($invoice), 'UTF-8');
        $pdf->render();

        return (string) $pdf->output();
    }

    /**
     * The same page for a browser to print. Dompdf cannot join the letters of
     * scripts such as Bangla, Hindi and Arabic; a browser can.
     */
    public function html(Invoice $invoice, bool $print = false): string
    {
        return view('pdf.invoice', [
            'invoice' => $invoice->loadMissing('items'),
            'paid' => $invoice->paidAmount(),
            'logo' => $this->logo(),
            'color' => Branding::current()['color'] ?? '#171717',
            'print' => $print,
        ])->render();
    }

    private function logo(): ?string
    {
        $path = Setting::read('logo_path');
        $disk = Storage::disk('public');

        return $path !== null && $disk->exists($path)
            ? 'data:'.$disk->mimeType($path).';base64,'.base64_encode((string) $disk->get($path))
            : null;
    }
}
