@if (!empty($data['unavailable']))
    <div class="alert alert-info">The Client Files module is not installed, so there is nothing to report here.</div>
@elseif (!empty($data['missing']))
    <div class="alert alert-warning">The Client Files tables in this database do not have the columns this report needs, so it cannot be shown. Missing: {{ implode(', ', $data['missing']) }}. The Client Files module may be a version this report does not know.</div>
@else
    @if (!$data['has_owner'])
        <div class="alert alert-warning">The column cf_files.owner_user_id is missing, so the Owner column below is empty.</div>
    @endif
    @if (!$data['has_stage_changed'])
        <div class="alert alert-info">The column cf_files.stage_changed_at is missing, so days in stage are counted from when each file was created.</div>
    @endif
    <p class="text-muted small">A snapshot of open client files right now. Client files are not tied to a mailbox, so this report covers all of them.</p>
    <div class="clearfix" style="margin-bottom:10px">
        <strong>{{ $data['open_files'] }}</strong> open files.
        <span class="pull-right">@include('reports::partials.csv_link', ['csvLabel' => 'Download stages CSV'])</span>
    </div>
    <table class="table table-condensed table-striped" style="max-width:700px">
        <thead><tr><th>Stage</th><th class="text-right">Open files</th><th class="text-right">Average days in stage</th></tr></thead>
        <tbody>
        @foreach ($data['stages'] as $s)
            <tr><td>{{ $s['stage'] }}</td><td class="text-right">{{ $s['open_files'] }}</td><td class="text-right">{{ $s['avg_days'] === null ? '-' : number_format($s['avg_days'], 1) }}</td></tr>
        @endforeach
        </tbody>
    </table>

    <div class="clearfix" style="margin:20px 0 10px">
        <h4 class="pull-left" style="margin:0">In their stage for {{ $data['stuck_days'] }} days or more</h4>
        <span class="pull-right">@include('reports::partials.csv_link', ['csvLabel' => 'Download stuck files CSV', 'csvExtra' => ['part' => 'stuck', 'stuck_days' => $data['stuck_days']]])</span>
    </div>
    <table class="table table-condensed table-striped">
        <thead><tr><th>File</th><th>Customer</th><th>Stage</th><th>Owner</th><th class="text-right">Days in stage</th></tr></thead>
        <tbody>
        @forelse ($data['stuck'] as $r)
            <tr class="{{ $r['days'] >= $data['stuck_days'] * 2 ? 'danger' : '' }}"><td>{{ $r['label'] }}</td><td>{{ $r['customer'] }}</td><td>{{ $r['stage'] }}</td><td>{!! $r['owner'] !== '' ? e($r['owner']) : '<em class="text-warning">unassigned</em>' !!}</td><td class="text-right">{{ $r['days'] }}</td></tr>
        @empty
            <tr><td colspan="5" class="text-muted">None.</td></tr>
        @endforelse
        </tbody>
    </table>
@endif
