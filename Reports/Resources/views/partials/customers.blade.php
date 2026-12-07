<div class="clearfix" style="margin-bottom:10px"><span class="pull-right">@include('reports::partials.csv_link')</span></div>
<table class="table table-condensed table-striped" style="max-width:800px">
    <thead><tr><th>#</th><th>Customer</th><th>Email</th><th class="text-right">Conversations</th></tr></thead>
    <tbody>
    @forelse ($data as $i => $r)
        <tr><td>{{ $i + 1 }}</td><td><a href="{{ route('customers.conversations', ['id' => $r['customer_id']]) }}">{{ $r['name'] }}</a></td><td>{{ $r['email'] }}</td><td class="text-right">{{ $r['conversations'] }}</td></tr>
    @empty
        <tr><td colspan="4" class="text-muted">No conversations in this period.</td></tr>
    @endforelse
    </tbody>
</table>
