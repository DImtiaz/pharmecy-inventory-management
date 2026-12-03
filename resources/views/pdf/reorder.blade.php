@extends('pdf.layout')
@section('content')
@forelse($groups as $group)
<h2>{{ $group['supplier'] }}</h2>
<table class="grid">
    <tr><th>#</th><th>Medicine</th><th>Generic</th><th class="right">In stock</th><th class="right">Sold 30d</th><th class="right">Suggested order</th></tr>
    @foreach($group['items'] as $n => $i)
    <tr>
        <td>{{ $n + 1 }}</td>
        <td>{{ $i['medicine'] }}</td>
        <td>{{ $i['generic_name'] }}</td>
        <td class="right">{{ $i['stock_text'] }}</td>
        <td class="right">{{ $i['sold_30_days'] }}</td>
        <td class="right"><b>{{ $i['suggested_text'] }}</b></td>
    </tr>
    @endforeach
</table>
@empty
<p>Nothing to reorder. / অর্ডার করার কিছু নেই।</p>
@endforelse
@endsection
