<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: freeserif; font-size: 10pt; color: #111; }
    h1 { font-size: 15pt; margin: 0; }
    h2 { font-size: 12pt; margin: 8px 0 4px; }
    .muted { color: #555; }
    .small { font-size: 8.5pt; }
    .right { text-align: right; }
    .center { text-align: center; }
    table.grid { width: 100%; border-collapse: collapse; margin-top: 6px; }
    table.grid th { background: #eee; border-bottom: 1px solid #999; padding: 4px; text-align: left; font-size: 9pt; }
    table.grid td { border-bottom: 1px solid #ddd; padding: 4px; font-size: 9pt; }
    table.grid tr.total td { font-weight: bold; border-top: 1px solid #333; }
    .header { border-bottom: 2px solid #0a7d5a; padding-bottom: 6px; margin-bottom: 8px; }
    .badge { color: #b00; font-weight: bold; }
</style>
</head>
<body>
<div class="header">
    <table width="100%"><tr>
        <td>
            <h1>{{ $shop->name }}</h1>
            <div class="small muted">{{ $shop->address }} @if($shop->phone) · {{ $shop->phone }} @endif</div>
            @if($shop->licence_no)<div class="small muted">Drug Licence / ড্রাগ লাইসেন্স: {{ $shop->licence_no }}</div>@endif
        </td>
        <td class="right">
            <h2>{{ $title }}</h2>
            @isset($subtitle)<div class="small">{{ $subtitle }}</div>@endisset
        </td>
    </tr></table>
</div>
@yield('content')
<p class="small muted" style="margin-top:14px">Generated {{ $generatedAt->format('d M Y h:i A') }}</p>
</body>
</html>
