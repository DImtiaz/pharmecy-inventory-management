@extends('pdf.layout')
@section('content')
<table width="100%" class="small"><tr>
    <td>Invoice / চালান: <b>{{ $sale->invoice_no }}</b><br>Date / তারিখ: {{ $sale->sold_at->format('d M Y h:i A') }}</td>
    <td class="right">
        @if($sale->customer)Customer / ক্রেতা: {{ $sale->customer->name }} ({{ $sale->customer->phone }})<br>@endif
        Salesman / বিক্রয়কর্মী: {{ $sale->user?->name }}
    </td>
</tr></table>
@if($sale->isVoided())<p class="badge">VOIDED / বাতিল — {{ $sale->void_reason }}</p>@endif
<table class="grid">
    <tr><th>#</th><th>Item / ওষুধ</th><th class="right">Qty / পরিমাণ</th><th class="right">MRP</th><th class="right">Disc. / ছাড়</th><th class="right">Total / মোট</th></tr>
    @foreach($sale->items as $i => $item)
    <tr>
        <td>{{ $i + 1 }}</td>
        <td>{{ $item->medicine->displayName() }}</td>
        <td class="right">{{ $item->unit_qty }} {{ $item->unit }}</td>
        <td class="right">{{ number_format((float) $item->mrp, 2) }}</td>
        <td class="right">{{ number_format((float) $item->discount_amount, 2) }}</td>
        <td class="right">{{ number_format((float) $item->line_total, 2) }}</td>
    </tr>
    @endforeach
    <tr class="total"><td colspan="5" class="right">Total / মোট (৳)</td><td class="right">{{ number_format((float) $sale->total, 2) }}</td></tr>
    <tr><td colspan="5" class="right">Discount / ছাড়</td><td class="right">{{ number_format((float) $sale->discount_total, 2) }}</td></tr>
    @foreach($sale->payments as $p)
    <tr><td colspan="5" class="right">{{ ucfirst($p->method) }}</td><td class="right">{{ number_format((float) $p->amount, 2) }}</td></tr>
    @endforeach
    @if((float) $sale->change_amount > 0)<tr><td colspan="5" class="right">Change / ফেরত</td><td class="right">{{ number_format((float) $sale->change_amount, 2) }}</td></tr>@endif
    @if((float) $sale->due_amount > 0)<tr><td colspan="5" class="right">Due (baki) / বাকি</td><td class="right">{{ number_format((float) $sale->due_amount, 2) }}</td></tr>@endif
</table>
<p class="small"><b>In words:</b> {{ \App\Support\AmountInWords::taka($sale->total) }}</p>
<p class="small center muted">{{ $settings['receipt_footer'] ?? '' }}</p>
@endsection
