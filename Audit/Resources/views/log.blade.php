{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Access log'))

@section('content')
<div class="container audit-page" style="max-width:1150px">
    <h2 style="margin:15px 0">{{ __('Audit') }}</h2>
    @include('audit::partials.nav', ['tab' => 'log'])

    <p class="text-help">
        {{ __('Who opened which conversation, and who exported data from these pages. Repeat views by the same person within :m minutes are one row.', ['m' => (int) config('audit.view_dedupe_minutes', 10)]) }}
        {{ __('Assignee and status changes are in each conversation\'s history. Sign-ins, sign-outs and failed sign-ins are in FreeScout\'s own log:') }}
        <a href="{{ route('logs', ['name' => 'users']) }}">{{ __('Manage, Logs, Users') }}</a>.
    </p>

    <form method="GET" action="{{ route('audit.log') }}" class="form-inline audit-filters" style="margin-bottom:15px">
        <div class="form-group">
            <label for="au-user">{{ __('User') }}</label>
            <select name="user" id="au-user" class="form-control input-sm">
                <option value="">{{ __('Anyone') }}</option>
                @foreach ($users as $u)
                    <option value="{{ $u->id }}" @if (($filters['user'] ?? null) === (int) $u->id) selected @endif>{{ $u->getFullName() }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label for="au-from">{{ __('From') }}</label>
            <input type="date" name="from" id="au-from" class="form-control input-sm" value="{{ $filters['from'] ?? '' }}">
        </div>
        <div class="form-group">
            <label for="au-to">{{ __('To') }}</label>
            <input type="date" name="to" id="au-to" class="form-control input-sm" value="{{ $filters['to'] ?? '' }}">
        </div>
        <div class="form-group">
            <label for="au-number">{{ __('Conversation #') }}</label>
            <input type="text" name="number" id="au-number" class="form-control input-sm" style="width:90px" value="{{ $filters['number'] ?? '' }}">
        </div>
        <div class="form-group">
            <label for="au-customer">{{ __('Customer email') }}</label>
            <input type="email" name="customer" id="au-customer" class="form-control input-sm" value="{{ $filters['customer'] ?? '' }}">
        </div>
        <div class="form-group">
            <label for="au-action">{{ __('Action') }}</label>
            <select name="action" id="au-action" class="form-control input-sm">
                <option value="">{{ __('Any') }}</option>
                <option value="view" @if (($filters['action'] ?? '') === 'view') selected @endif>{{ __('Viewed') }}</option>
                <option value="export" @if (($filters['action'] ?? '') === 'export') selected @endif>{{ __('Exported') }}</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary btn-sm" id="au-filter">{{ __('Filter') }}</button>
        <a href="{{ route('audit.log') }}" class="btn btn-link btn-sm">{{ __('Reset') }}</a>
        <a href="{{ route('audit.log.csv', $filters) }}" class="btn btn-default btn-sm pull-right" id="au-csv">{{ __('Export CSV') }}</a>
    </form>

    <table class="table table-striped table-condensed audit-log-table">
        <thead>
            <tr>
                <th>{{ __('When (server time)') }}</th>
                <th>{{ __('Last seen') }}</th>
                <th>{{ __('User') }}</th>
                <th>{{ __('Action') }}</th>
                <th>{{ __('Conversation') }}</th>
                <th>{{ __('Customer') }}</th>
                <th>{{ __('Views') }}</th>
                <th>{{ __('IP') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td>{{ $r->created_at ? $r->created_at->format('Y-m-d H:i') : '' }}</td>
                    <td>{{ $r->last_seen_at ? $r->last_seen_at->format('Y-m-d H:i') : '' }}</td>
                    <td>{{ $r->user_name }}</td>
                    <td>{{ $r->action === 'view' ? __('Viewed') : __('Exported') }}@if ($r->detail): {{ $r->detail }}@endif</td>
                    <td>
                        @if ($r->conversation_id)
                            <a href="{{ url('/conversation/' . (int) $r->conversation_id) }}">#{{ $r->conversation_number }}</a>
                        @endif
                    </td>
                    <td>{{ $r->customer_email }}</td>
                    <td>{{ $r->view_count }}</td>
                    <td>{{ $r->ip }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-help">{{ __('No rows match.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="audit-total text-help">{{ __('Rows: :n', ['n' => $rows->total()]) }}</div>
    {{ $rows->links() }}

    <hr>
    <h4>{{ __('Keep access log rows') }}</h4>
    <form method="POST" action="{{ route('audit.log.settings') }}" class="form-inline">
        {{ csrf_field() }}
        <input type="number" name="log_retention_days" id="au-days" min="{{ $min_days }}" class="form-control input-sm" style="width:100px" value="{{ $log_days }}">
        {{ __('days (at least :min). Older rows are deleted by the daily audit:prune task.', ['min' => $min_days]) }}
        <button type="submit" class="btn btn-default btn-sm" id="au-days-save">{{ __('Save') }}</button>
    </form>
</div>
@endsection
