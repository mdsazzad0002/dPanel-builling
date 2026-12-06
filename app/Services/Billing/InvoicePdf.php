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
        $pdf->loadHtml(view('pdf.invoice', [
            'invoice' => $invoice->loadMissing('items'),
            'paid' => $invoice->paidAmount(),
            'logo' => $this->logo(),
            'color' => Branding::current()['color'] ?? '#171717',
        ])->render(), 'UTF-8');
        $pdf->render();

        return (string) $pdf->output();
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
