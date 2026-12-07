@php
    $days = $data['days'];
    $n = max(1, count($days));
    $max = max(1, $data['max']);
    $left = 40; $top = 10; $plotW = 900; $plotH = 200;
    $slot = $plotW / $n;
    $barW = max(0.5, $slot * 0.4);
    $every = max(1, (int) ceil($n / 8));
    $y = function ($v) use ($top, $plotH, $max) { return round($top + $plotH - ($v / $max) * $plotH, 2); };
@endphp
<div class="clearfix" style="margin-bottom:10px">
    <strong>{{ $data['total_created'] }}</strong> created, <strong>{{ $data['total_closed'] }}</strong> closed in this period.
    <span class="pull-right">@include('reports::partials.csv_link')</span>
</div>

<svg class="reports-chart" viewBox="0 0 {{ $left + $plotW + 10 }} {{ $top + $plotH + 30 }}" width="100%" role="img" aria-label="Conversations created and closed per day" style="max-height:320px;font-family:sans-serif">
    @foreach (array_unique([0, (int) round($max / 2), $max]) as $g)
        <line x1="{{ $left }}" x2="{{ $left + $plotW }}" y1="{{ $y($g) }}" y2="{{ $y($g) }}" stroke="#e3e3e3" stroke-width="1"/>
        <text x="{{ $left - 5 }}" y="{{ $y($g) + 4 }}" text-anchor="end" font-size="11" fill="#777">{{ $g }}</text>
    @endforeach
    @foreach ($days as $i => $d)
        @php $x = $left + $i * $slot + ($slot - 2 * $barW) / 2; @endphp
        <rect x="{{ round($x, 2) }}" y="{{ $y($d['created']) }}" width="{{ round($barW, 2) }}" height="{{ round($top + $plotH - $y($d['created']), 2) }}" fill="#3c8dbc"><title>{{ $d['date'] }}: {{ $d['created'] }} created</title></rect>
        <rect x="{{ round($x + $barW, 2) }}" y="{{ $y($d['closed']) }}" width="{{ round($barW, 2) }}" height="{{ round($top + $plotH - $y($d['closed']), 2) }}" fill="#7cb85c"><title>{{ $d['date'] }}: {{ $d['closed'] }} closed</title></rect>
        @if ($i % $every === 0)
            <text x="{{ round($left + $i * $slot + $slot / 2, 2) }}" y="{{ $top + $plotH + 18 }}" text-anchor="middle" font-size="11" fill="#777">{{ \Carbon\Carbon::parse($d['date'])->format('M j') }}</text>
        @endif
    @endforeach
    <line x1="{{ $left }}" x2="{{ $left + $plotW }}" y1="{{ $top + $plotH }}" y2="{{ $top + $plotH }}" stroke="#999" stroke-width="1"/>
</svg>
<p class="small"><span style="display:inline-block;width:10px;height:10px;background:#3c8dbc"></span> Created &nbsp; <span style="display:inline-block;width:10px;height:10px;background:#7cb85c"></span> Closed</p>

<table class="table table-condensed table-striped" style="max-width:500px">
    <thead><tr><th>Date</th><th class="text-right">Created</th><th class="text-right">Closed</th></tr></thead>
    <tbody>
    @foreach (array_reverse($days) as $d)
        <tr><td>{{ \Carbon\Carbon::parse($d['date'])->format('D, M j, Y') }}</td><td class="text-right">{{ $d['created'] }}</td><td class="text-right">{{ $d['closed'] }}</td></tr>
    @endforeach
    </tbody>
</table>
