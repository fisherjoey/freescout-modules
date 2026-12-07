<div class="clearfix" style="margin-bottom:10px"><span class="pull-right">@include('reports::partials.csv_link')</span></div>
<table class="table table-condensed table-striped">
    <thead><tr><th>Person</th><th class="text-right">Assigned now (open)</th><th class="text-right">Replies sent</th><th class="text-right">Closed</th></tr></thead>
    <tbody>
    @forelse ($data as $r)
        <tr><td>{{ $r['name'] }} <span class="text-muted small">{{ $r['email'] }}</span></td><td class="text-right">{{ $r['assigned'] }}</td><td class="text-right">{{ $r['replies'] }}</td><td class="text-right">{{ $r['closed'] }}</td></tr>
    @empty
        <tr><td colspan="4" class="text-muted">No users.</td></tr>
    @endforelse
    </tbody>
</table>
<p class="text-muted small">"Assigned now" counts Active and Pending conversations assigned to the person today, whatever the period. Replies and closures are counted in the period.</p>
