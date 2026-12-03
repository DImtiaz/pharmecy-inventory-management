@extends('pdf.layout')
@section('content')
<table class="grid">
    <tr>
        @foreach($result['columns'] as $c)
        <th class="{{ in_array($c['type'], ['money', 'number']) ? 'right' : '' }}">{{ $c['label'] }}</th>
        @endforeach
    </tr>
    @forelse($result['rows'] as $row)
    <tr>
        @foreach($result['columns'] as $c)
        @php($v = $row[$c['key']] ?? null)
        <td class="{{ in_array($c['type'], ['money', 'number']) ? 'right' : '' }}">{{ $c['type'] === 'money' ? number_format((float) $v, 2) : $v }}</td>
        @endforeach
    </tr>
    @empty
    <tr><td colspan="{{ count($result['columns']) }}" class="center muted">No data / কোনো তথ্য নেই</td></tr>
    @endforelse
    @if($result['totals'])
    <tr class="total">
        @foreach($result['columns'] as $i => $c)
        @php($v = $result['totals'][$c['key']] ?? null)
        <td class="{{ in_array($c['type'], ['money', 'number']) ? 'right' : '' }}">{{ $i === 0 ? 'Total / মোট' : ($v === null ? '' : ($c['type'] === 'money' ? number_format((float) $v, 2) : $v)) }}</td>
        @endforeach
    </tr>
    @endif
</table>
@endsection
