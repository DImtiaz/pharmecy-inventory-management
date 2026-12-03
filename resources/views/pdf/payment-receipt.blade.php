@extends('pdf.layout')
@section('content')
<table class="grid">
    <tr><td width="40%">{{ $partyLabel }}</td><td><b>{{ $party }}</b></td></tr>
    <tr><td>Date / তারিখ</td><td>{{ $payment->paid_on->format('d M Y') }}</td></tr>
    <tr><td>Amount / পরিমাণ</td><td><b>৳ {{ number_format((float) $payment->amount, 2) }}</b></td></tr>
    <tr><td>In words</td><td>{{ \App\Support\AmountInWords::taka($payment->amount) }}</td></tr>
    <tr><td>Method / পদ্ধতি</td><td>{{ ucfirst($payment->method) }}</td></tr>
    @if($payment->note)<tr><td>Note / নোট</td><td>{{ $payment->note }}</td></tr>@endif
    <tr><td>Balance due after / অবশিষ্ট বাকি</td><td>৳ {{ number_format((float) $balance, 2) }}</td></tr>
    <tr><td>Received by / গ্রহণকারী</td><td>{{ $payment->user?->name }}</td></tr>
</table>
<p style="margin-top:40px">______________________<br><span class="small">Signature / স্বাক্ষর</span></p>
@endsection
