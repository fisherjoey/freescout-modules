@extends('layouts.app')

@section('title', 'Reports: ' . $title)

@section('content')
<div class="container reports-page" style="max-width:1100px">
    <h2 style="margin:15px 0">Reports</h2>

    <ul class="nav nav-tabs" style="margin-bottom:15px">
        @foreach ($tabs as $key => $label)
            <li class="{{ $key === $report ? 'active' : '' }}"><a href="{{ route('reports.show', array_merge(['report' => $key], $filters->query())) }}">{{ $label }}</a></li>
        @endforeach
    </ul>

    <form method="GET" action="{{ route('reports.show', ['report' => $report]) }}" class="form-inline reports-filters" style="margin-bottom:15px">
        @if ($report === 'clientfiles')
            @foreach ($filters->query() as $k => $v)
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
            @endforeach
        @else
        <div class="form-group">
            <label for="rp-preset">Period</label>
            <select name="preset" id="rp-preset" class="form-control input-sm">
                @foreach ($presets as $key => $label)
                    <option value="{{ $key }}" @if ($filters->preset === $key) selected @endif>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label for="rp-from">From</label>
            <input type="date" name="from" id="rp-from" class="form-control input-sm" value="{{ $filters->from->format('Y-m-d') }}">
        </div>
        <div class="form-group">
            <label for="rp-to">To</label>
            <input type="date" name="to" id="rp-to" class="form-control input-sm" value="{{ $filters->to->format('Y-m-d') }}">
        </div>
        <div class="form-group">
            <label for="rp-mailbox">Mailbox</label>
            <select name="mailbox" id="rp-mailbox" class="form-control input-sm">
                <option value="">All my mailboxes</option>
                @foreach ($mailboxes as $mb)
                    <option value="{{ $mb->id }}" @if ($filters->mailboxId === (int) $mb->id) selected @endif>{{ $mb->name }}</option>
                @endforeach
            </select>
        </div>
        @endif
        @if ($report === 'clientfiles')
            <div class="form-group">
                <label for="rp-stuck">Stuck after</label>
                <input type="number" min="1" max="365" name="stuck_days" id="rp-stuck" class="form-control input-sm" style="width:70px" value="{{ $filters->stuckDays }}"> days
            </div>
        @endif
        <button type="submit" class="btn btn-primary btn-sm">Show</button>
    </form>

    @if ($filters->invalidDates)
        <div class="alert alert-warning">The custom dates were not valid, so the last 30 days are shown.</div>
    @endif

    @if ($report !== 'clientfiles')
        <p class="text-muted small">
            {{ $filters->from->format('M j, Y') }} to {{ $filters->to->format('M j, Y') }} ({{ $filters->tz }}).
            {{ $filters->mailboxId ? 'One mailbox.' : 'All mailboxes you can access (' . count($filters->allowedMailboxIds) . ').' }}
            @if ($filters->onlyAssignedUserId !== null)
                Your account can see only assigned conversations, so these numbers cover only conversations assigned to you or started by you.
            @endif
        </p>
    @endif

    @include('reports::partials.' . $report)
</div>
@endsection

@section('javascript')
    (function () {
        var preset = document.getElementById('rp-preset');
        ['rp-from', 'rp-to'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el && preset) {
                el.addEventListener('change', function () { preset.value = 'custom'; });
            }
        });
    })();
@endsection
