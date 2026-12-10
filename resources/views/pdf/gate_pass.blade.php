<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 28px 34px 45px; }
        body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 11px; }
        .header { border-bottom: 3px solid #1f4e78; padding-bottom: 12px; margin-bottom: 18px; }
        .brand { font-size: 22px; font-weight: bold; color: #1f4e78; }
        .title { float: right; font-size: 20px; font-weight: bold; }
        .meta { width: 100%; margin-bottom: 16px; border-collapse: collapse; }
        .meta td { width: 50%; vertical-align: top; padding: 3px 0; line-height: 1.5; }
        table.lines { width: 100%; border-collapse: collapse; }
        .lines th { background: #1f4e78; color: white; padding: 7px 6px; text-align: left; }
        .lines td { padding: 7px 6px; border-bottom: 1px solid #d8dee9; }
        .lines tfoot td { font-weight: bold; border-top: 2px solid #1f4e78; background: #f8fafc; }
        .num { text-align: right; }
        .notes { clear: both; padding-top: 20px; }
        .signature { margin-top: 48px; width: 100%; }
        .signature td { width: 50%; padding-top: 24px; border-top: 1px solid #777; }
        .footer { position: fixed; bottom: -28px; left: 0; right: 0; text-align: center; color: #6b7280; font-size: 9px; }
        .page-number:after { content: counter(page); }
    </style>
</head>
<body>
@php
    $logoSrc = null;
    if (!empty($setting?->logo)) {
        $logoPath = public_path('images/'.$setting->logo);
        if (is_readable($logoPath) && ($logoData = @file_get_contents($logoPath)) !== false) {
            $ext = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
            $mime = $ext === 'svg' ? 'image/svg+xml' : ($ext === 'jpg' ? 'image/jpeg' : 'image/'.$ext);
            $logoSrc = 'data:'.$mime.';base64,'.base64_encode($logoData);
        }
    }
    $fmtQty = fn ($v) => rtrim(rtrim(number_format((float) ($v ?? 0), 2, '.', ','), '0'), '.');
    $totalDelivered = $gatePass->items->sum(fn ($i) => (float) ($i->delivered_quantity ?? 0));
    $totalAccepted = $gatePass->items->sum(fn ($i) => (float) ($i->accepted_quantity ?? 0));
    $totalRejected = $gatePass->items->sum(fn ($i) => (float) ($i->rejected_quantity ?? 0));
    $statusLabel = ucwords(str_replace('_', ' ', (string) ($gatePass->status ?? '')));
    $deliveredDisplay = $gatePass->delivered_at
        ? \Carbon\Carbon::parse($gatePass->delivered_at)->format('d M Y h:i A')
        : '—';
@endphp

<div class="header">
    @if($logoSrc)<img src="{{ $logoSrc }}" alt="Al Madina Electronics" style="max-height:52px;max-width:145px;vertical-align:middle;margin-right:12px">@endif
    <span class="brand">{{ $setting->CompanyName ?? $setting->company_name ?? 'Al Madina Electronics' }}</span>
    <span class="title">GATE PASS</span>
</div>

<table class="meta">
    <tr>
        <td>
            <strong>Gate Pass #:</strong> {{ $gatePass->number }}<br>
            <strong>Delivery Date:</strong> {{ $deliveredDisplay }}<br>
            <strong>Receipt Type:</strong> {{ $gatePass->purchase_order_id ? 'Purchase Order' : 'Direct Receipt' }}<br>
            @if($gatePass->purchaseOrder)
                <strong>PO Number:</strong> {{ $gatePass->purchaseOrder->number }}<br>
            @endif
            <strong>Status:</strong> {{ $statusLabel }}
        </td>
        <td>
            <strong>Supplier:</strong> {{ $gatePass->provider?->name ?: '—' }}<br>
            <strong>Destination:</strong> {{ $gatePass->warehouse?->name ?: '—' }}<br>
            <strong>Supplier GP #:</strong> {{ $gatePass->supplier_gate_pass_number ?: '—' }}<br>
            <strong>Vehicle / Bilty:</strong> {{ $gatePass->vehicle_number ?: '—' }} / {{ $gatePass->bilty_number ?: '—' }}<br>
            @if($gatePass->driver_name || $gatePass->driver_phone)
                <strong>Driver:</strong> {{ trim(($gatePass->driver_name ?: '') . ($gatePass->driver_phone ? ' (' . $gatePass->driver_phone . ')' : '')) }}
            @endif
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
        <tr>
            <th style="width:6%">#</th>
            <th style="width:44%">Product / Model</th>
            <th style="width:20%">Code / SKU</th>
            <th class="num" style="width:10%">Delivered</th>
            <th class="num" style="width:10%">Accepted</th>
            <th class="num" style="width:10%">Rejected</th>
        </tr>
    </thead>
    <tbody>
        @foreach($gatePass->items as $i => $item)
            @php
                $productName = $item->product_name ?: $item->purchaseOrderItem?->product_name ?: '—';
                $variantName = $item->variant_name ?: $item->purchaseOrderItem?->variant_name;
                $sku = $item->sku ?: $item->purchaseOrderItem?->sku ?: '—';
            @endphp
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    {{ $productName }}
                    @if($variantName)<br><small>{{ $variantName }}</small>@endif
                </td>
                <td>{{ $sku }}</td>
                <td class="num">{{ $fmtQty($item->delivered_quantity) }}</td>
                <td class="num">{{ $fmtQty($item->accepted_quantity) }}</td>
                <td class="num">{{ $fmtQty($item->rejected_quantity) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="3" class="num">Total ({{ $gatePass->items->count() }} item{{ $gatePass->items->count() === 1 ? '' : 's' }}):</td>
            <td class="num">{{ $fmtQty($totalDelivered) }}</td>
            <td class="num">{{ $fmtQty($totalAccepted) }}</td>
            <td class="num">{{ $fmtQty($totalRejected) }}</td>
        </tr>
    </tfoot>
</table>

<div class="notes">
    @if($gatePass->notes)
        <strong>Notes</strong>
        <p>{!! nl2br(e($gatePass->notes)) !!}</p>
    @endif
</div>

<table class="signature">
    <tr>
        <td>Received by</td>
        <td style="text-align:right">Authorized signature</td>
    </tr>
</table>

<div class="footer">{{ $gatePass->number }} · Page <span class="page-number"></span></div>
</body>
</html>
