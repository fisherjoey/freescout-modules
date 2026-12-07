@php
    $fr = $data['first_reply'];
    $cl = $data['close'];
    $fmt = function ($h) { return $h === null ? 'n/a' : number_format($h, 2) . ' h'; };
@endphp
<div class="clearfix" style="margin-bottom:10px"><span class="pull-right">@include('reports::partials.csv_link')</span></div>
<table class="table table-condensed" style="max-width:700px">
    <thead><tr><th>Measure</th><th class="text-right">Hours</th><th class="text-right">Based on</th></tr></thead>
    <tbody>
        <tr><td>Time to first reply, median</td><td class="text-right">{{ $fmt($fr['median_hours']) }}</td><td class="text-right">{{ $fr['count'] }} conversations</td></tr>
        <tr><td>Time to first reply, 90th percentile</td><td class="text-right">{{ $fmt($fr['p90_hours']) }}</td><td class="text-right">{{ $fr['count'] }} conversations</td></tr>
        <tr><td>Still awaiting a first reply</td><td class="text-right">-</td><td class="text-right">{{ $fr['awaiting'] }} conversations</td></tr>
        <tr><td>Time to close, median</td><td class="text-right">{{ $fmt($cl['median_hours']) }}</td><td class="text-right">{{ $cl['count'] }} conversations</td></tr>
    </tbody>
</table>
<p class="text-muted small">
    First reply: customer-started conversations created in this period, from creation to the first reply a team member sent (notes do not count).
    Time to close: conversations closed in this period that are still closed, from creation to closing. Calendar hours, not business hours.
</p>
