<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice['number'] }}</title>
    <style>
        body { font: 13px DejaVu Sans, sans-serif; color: #172033; margin: 42px; }
        h1 { margin: 0 0 8px; font-size: 24px; }
        .muted { color: #526176; }
        .meta { margin: 28px 0; line-height: 1.7; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #dbe2ea; padding: 11px 8px; text-align: left; }
        .amount { text-align: right; }
        .balance { background: #eef4ff; font-weight: bold; }
    </style>
</head>
<body>
    <h1>{{ $company }}</h1>
    <p class="muted">Rental invoice {{ $invoice['number'] }}</p>
    <div class="meta">
        <strong>Bill to</strong><br>
        {{ $invoice['customer'] ?: 'Customer unavailable' }}<br>
        Booking #{{ $invoice['id'] }}<br>
        Status: {{ $invoice['status'] }}
    </div>
    <table>
        <thead><tr><th>Description</th><th class="amount">Amount ({{ $currency }})</th></tr></thead>
        <tbody>
            <tr>
                <td>{{ $invoice['vehicle'] ?: 'Vehicle rental' }}<br>
                    <span class="muted">{{ $invoice['pickup_date'] }} to {{ $invoice['return_date'] }}</span>
                </td>
                <td class="amount">{{ number_format($invoice['charges'], 2) }}</td>
            </tr>
            @if ($invoice['reductions'] > 0)
                <tr><td>Billing reductions</td><td class="amount">−{{ number_format($invoice['reductions'], 2) }}</td></tr>
                <tr><td>Net billed</td><td class="amount">{{ number_format($invoice['total'], 2) }}</td></tr>
            @endif
            <tr><td>Net payments</td><td class="amount">{{ number_format($invoice['received'], 2) }}</td></tr>
            <tr class="balance"><td>Balance due</td><td class="amount">{{ number_format($invoice['balance'], 2) }}</td></tr>
            @if ($invoice['credit'] > 0)
                <tr><td>Customer credit</td><td class="amount">{{ number_format($invoice['credit'], 2) }}</td></tr>
            @endif
        </tbody>
    </table>
</body>
</html>
