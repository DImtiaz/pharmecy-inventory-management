@extends('pdf.layout')
@section('content')
<table width="100%" class="small"><tr>
    <td>Supplier / সরবরাহকারী: <b>{{ $purchase->supplier?->name }}</b><br>Supplier invoice: {{ $purchase->supplier_invoice_no ?? '—' }}</td>
    <td class="right">Date / তারিখ: {{ $purchase->purchase_date->format('d M Y') }}<br>Entered by: {{ $purchase->user?->name }}</td>
</tr></table>
@if($purchase->isVoided())<p class="badge">VOIDED / বাতিল — {{ $purchase->void_reason }}</p>@endif
<table class="grid">
    <tr><th>#</th><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="right">Qty</th><th class="right">Price/unit</th><th class="right">MRP/pc</th><th class="right">Total</th></tr>
    @foreach($purchase->items as $i => $item)
    <tr>
        <td>{{ $i + 1 }}</td>
        <td>{{ $item->medicine->displayName() }}</td>
        <td>{{ $item->batch_no }}</td>
        <td>{{ $item->expiry_date->format('m/y') }}</td>
        <td class="right">{{ $item->pack_qty }} {{ $item->pack_unit }}@if($item->bonus_qty) +{{ $item->bonus_qty }}@endif</td>
        <td class="right">{{ number_format((float) $item->pack_price, 2) }}</td>
        <td class="right">{{ number_format((float) $item->mrp, 2) }}</td>
        <td class="right">{{ number_format((float) $item->line_total, 2) }}</td>
    </tr>
    @endforeach
    <tr><td colspan="7" class="right">Subtotal</td><td class="right">{{ number_format((float) $purchase->subtotal, 2) }}</td></tr>
    <tr><td colspan="7" class="right">Discount</td><td class="right">{{ number_format((float) $purchase->discount, 2) }}</td></tr>
    <tr class="total"><td colspan="7" class="right">Total / মোট (৳)</td><td class="right">{{ number_format((float) $purchase->total, 2) }}</td></tr>
    <tr><td colspan="7" class="right">Paid / পরিশোধিত</td><td class="right">{{ number_format((float) $purchase->paid_amount, 2) }}</td></tr>
</table>
<p class="small"><b>In words:</b> {{ \App\Support\AmountInWords::taka($purchase->total) }}</p>
@endsection
