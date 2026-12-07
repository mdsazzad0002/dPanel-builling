@use('App\Support\Countries')
@use('App\Support\Money')
@use('App\Enums\InvoiceStatus')
@php
    $client = $invoice->client;
    $money = fn (int $amount) => Money::format($amount, $invoice->currency);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">@if ($print)<meta name="viewport" content="width=device-width">@endif
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        @page { margin: 18mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #222; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 6px 4px; text-align: left; vertical-align: top; }
        h1 { margin: 0; font-size: 20pt; color: {{ $color }}; }
        .right { text-align: right; }
        .muted { color: #666; font-size: 9pt; }
        .lines { margin-top: 24px; }
        .lines th { border-bottom: 2px solid {{ $color }}; }
        .lines td { border-bottom: 1px solid #ddd; }
        .total td { font-weight: bold; font-size: 12pt; }
        @if ($print)
            body { font-family: system-ui, sans-serif; max-width: 174mm; margin: 24px auto; padding: 0 12px; }
            @media print { body { max-width: none; margin: 0; padding: 0; } }
        @endif
    </style>
    @if ($print)<script>addEventListener('load', () => print())</script>@endif
</head>
<body>
    <table>
        <tr>
            <td>
                @if ($logo)<img src="{{ $logo }}" style="max-height: 50px; max-width: 200px"><br>@endif
                <strong>{{ $invoice->seller['name'] ?? '' }}</strong><br>
                {!! nl2br(e($invoice->seller['address'] ?? '')) !!}
                @if (filled($invoice->seller['tax_number'] ?? null))<br>Tax number: {{ $invoice->seller['tax_number'] }}@endif
            </td>
            <td class="right">
                <h1>Invoice</h1>
                {{ $invoice->number }}<br>
                <strong>{{ ucfirst($invoice->status->value) }}</strong><br>
                <span class="muted">
                    Date: {{ $invoice->created_at->toFormattedDateString() }}<br>
                    @if ($invoice->paid_at !== null)
                        Paid: {{ $invoice->paid_at?->toFormattedDateString() }}
                    @else
                        Due: {{ $invoice->due_at?->toFormattedDateString() }}
                    @endif
                </span>
            </td>
        </tr>
    </table>

    <p>
        <span class="muted">Invoice to</span><br>
        <strong>{{ ($client['company'] ?? null) ?: $client['name'] }}</strong><br>
        @if (filled($client['company'] ?? null)){{ $client['name'] }}<br>@endif
        {{ $client['address'] }}<br>
        {{ collect([$client['city'], $client['state'], $client['postcode']])->filter()->implode(', ') }}<br>
        {{ Countries::name((string) $client['country']) }}<br>
        {{ $client['email'] }}
        @if (filled($client['tax_number'] ?? null))<br>Tax number: {{ $client['tax_number'] }}@endif
    </p>

    <table class="lines">
        <tr><th>Description</th><th class="right">Amount</th></tr>
        @foreach ($invoice->items as $item)
            <tr><td>{{ $item->description }}</td><td class="right">{{ $money($item->amount) }}</td></tr>
        @endforeach
    </table>

    <table style="width: 55%; margin-left: 45%; margin-top: 12px">
        <tr><td>Subtotal</td><td class="right">{{ $money($invoice->subtotal) }}</td></tr>
        @if ($invoice->discount > 0)<tr><td>Discount</td><td class="right">-{{ $money($invoice->discount) }}</td></tr>@endif
        @if ($invoice->tax_rate > 0)<tr><td>{{ $invoice->tax_name }} ({{ (float) Money::toDecimal($invoice->tax_rate) }}%)</td><td class="right">{{ $money($invoice->tax) }}</td></tr>@endif
        <tr class="total"><td>Total</td><td class="right">{{ $money($invoice->total) }}</td></tr>
        @if ($paid > 0)<tr><td>Paid</td><td class="right">{{ $money($paid) }}</td></tr>@endif
    </table>
</body>
</html>
