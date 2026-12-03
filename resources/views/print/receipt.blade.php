@php $width = ($settings['printer_width'] ?? '80mm') === '58mm' ? '58mm' : '80mm'; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $sale->invoice_no }}</title>
@vite(['resources/css/receipt.css'])
<style>
    @page { size: {{ $width }} auto; margin: 0; }
    body { width: {{ $width }}; }
</style>
</head>
<body onload="window.print()">
<div class="receipt">
    <div class="center">
        <div class="shop">{{ $shop->name }}</div>
        @if($shop->address)<div>{{ $shop->address }}</div>@endif
        @if($shop->phone)<div>{{ $shop->phone }}</div>@endif
        @if($shop->licence_no)<div>DL: {{ $shop->licence_no }}</div>@endif
    </div>
    <hr>
    <div>Invoice/চালান: <b>{{ $sale->invoice_no }}</b></div>
    <div>{{ $sale->sold_at->format('d/m/Y h:i A') }}</div>
    @if($sale->customer)<div>Customer: {{ $sale->customer->name }} {{ $sale->customer->phone }}</div>@endif
    @if($sale->isVoided())<div class="center"><b>*** VOIDED / বাতিল ***</b></div>@endif
    <hr>
    <table>
        @foreach($sale->items as $item)
        <tr><td colspan="3">{{ $item->medicine->displayName() }}</td></tr>
        <tr class="sub">
            <td>{{ $item->unit_qty }} {{ $item->unit }} × {{ number_format((float) $item->gross / max(1, $item->unit_qty), 2) }}</td>
            <td class="right">@if((float) $item->discount_amount > 0)-{{ number_format((float) $item->discount_amount, 2) }}@endif</td>
            <td class="right">{{ number_format((float) $item->line_total, 2) }}</td>
        </tr>
        @endforeach
    </table>
    <hr>
    <table>
        @if((float) $sale->discount_total > 0)
        <tr><td>Discount/ছাড়</td><td class="right">{{ number_format((float) $sale->discount_total, 2) }}</td></tr>
        @endif
        <tr class="big"><td>TOTAL/মোট ৳</td><td class="right">{{ number_format((float) $sale->total, 2) }}</td></tr>
        @foreach($sale->payments as $p)
        <tr><td>{{ ucfirst($p->method) }}</td><td class="right">{{ number_format((float) $p->amount + ($p->method === 'cash' ? (float) $sale->change_amount : 0), 2) }}</td></tr>
        @endforeach
        @if((float) $sale->change_amount > 0)
        <tr><td>Change/ফেরত</td><td class="right">{{ number_format((float) $sale->change_amount, 2) }}</td></tr>
        @endif
        @if((float) $sale->due_amount > 0)
        <tr><td>Due/বাকি</td><td class="right">{{ number_format((float) $sale->due_amount, 2) }}</td></tr>
        @endif
    </table>
    <div class="words">{{ \App\Support\AmountInWords::taka($sale->total) }}</div>
    <hr>
    <div>Served by/বিক্রয়কর্মী: {{ $sale->user?->name }}</div>
    <div class="center footer">{{ $settings['receipt_footer'] ?? '' }}</div>
</div>
</body>
</html>
