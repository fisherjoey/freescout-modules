{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Access log'))

@section('stylesheets')
    @parent
    @include('audit::partials.styles')
@endsection

@php
    $initials = function ($name) {
        $parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
        $out = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            $out .= mb_strtoupper(mb_substr($p, 0, 1));
        }
        return $out !== '' ? $out : '?';
    };
    $exact = function ($t) {
        return $t ? $t->format('Y-m-d H:i') : '';
    };
    $filtered = count($filters) > 0;
@endphp

@section('content')
<div class="container audit-page au">
    @include('audit::partials.nav', ['tab' => 'log'])

    <p class="au-lead">
        {{ __('Who opened which conversation, and who exported data from these pages. Repeat views by the same person within :m minutes are one row.', ['m' => (int) config('audit.view_dedupe_minutes', 10)]) }}
        {{ __('Assignee and status changes are in each conversation\'s history. Sign-ins, sign-outs and failed sign-ins are in FreeScout\'s own log:') }}
        <a href="{{ route('logs', ['name' => 'users']) }}">{{ __('Manage, Logs, Users') }}</a>.
    </p>

    <form method="GET" action="{{ route('audit.log') }}" class="au-filters audit-filters" aria-label="{{ __('Filter the access log') }}">
        <div class="au-field">
            <label for="au-user" class="au-label">{{ __('User') }}</label>
            <select name="user" id="au-user" class="form-control input-sm au-w-user">
                <option value="">{{ __('Anyone') }}</option>
                @foreach ($users as $u)
                    <option value="{{ $u->id }}" @if (($filters['user'] ?? null) === (int) $u->id) selected @endif>{{ $u->getFullName() }}</option>
                @endforeach
            </select>
        </div>
        <div class="au-field">
            <label for="au-from" class="au-label">{{ __('From') }}</label>
            <input type="date" name="from" id="au-from" class="form-control input-sm au-w-date" value="{{ $filters['from'] ?? '' }}">
        </div>
        <div class="au-field">
            <label for="au-to" class="au-label">{{ __('To') }}</label>
            <input type="date" name="to" id="au-to" class="form-control input-sm au-w-date" value="{{ $filters['to'] ?? '' }}">
        </div>
        <div class="au-field">
            <label for="au-number" class="au-label">{{ __('Conversation #') }}</label>
            <input type="text" inputmode="numeric" name="number" id="au-number" class="form-control input-sm au-w-num" value="{{ $filters['number'] ?? '' }}">
        </div>
        <div class="au-field">
            <label for="au-customer" class="au-label">{{ __('Customer email') }}</label>
            <input type="email" name="customer" id="au-customer" class="form-control input-sm au-w-email" value="{{ $filters['customer'] ?? '' }}">
        </div>
        <div class="au-field">
            <label for="au-action" class="au-label">{{ __('Action') }}</label>
            <select name="action" id="au-action" class="form-control input-sm au-w-action">
                <option value="">{{ __('Any') }}</option>
                <option value="view" @if (($filters['action'] ?? '') === 'view') selected @endif>{{ __('Viewed') }}</option>
                <option value="export" @if (($filters['action'] ?? '') === 'export') selected @endif>{{ __('Exported') }}</option>
            </select>
        </div>
        <div class="au-field au-filter-actions">
            <button type="submit" class="btn btn-primary btn-sm" id="au-filter">{{ __('Apply filters') }}</button>
            @if ($filtered)
                <a href="{{ route('audit.log') }}" class="btn btn-link btn-sm">{{ __('Clear filters') }}</a>
            @endif
        </div>
    </form>

    <div class="au-toolbar">
        <div class="au-count audit-total">
            {{ __('Rows: :n', ['n' => $rows->total()]) }}
            @if ($filtered)<span class="au-muted">{{ __('(filtered)') }}</span>@endif
        </div>
        <a href="{{ route('audit.log.csv', $filters) }}" class="btn btn-default btn-sm au-btn-icon" id="au-csv"><i class="glyphicon glyphicon-download-alt" aria-hidden="true"></i>{{ $filtered ? __('Export these rows (CSV)') : __('Export all rows (CSV)') }}</a>
    </div>

    <div class="au-card">
        @if ($rows->count())
            <table class="au-table audit-log-table">
                <caption class="sr-only">{{ __('Access log. Times are server time.') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ __('When (server time)') }}</th>
                        <th scope="col">{{ __('Last seen') }}</th>
                        <th scope="col">{{ __('User') }}</th>
                        <th scope="col">{{ __('Action') }}</th>
                        <th scope="col">{{ __('Conversation') }}</th>
                        <th scope="col">{{ __('Customer') }}</th>
                        <th scope="col" class="au-n">{{ __('Views') }}</th>
                        <th scope="col">{{ __('IP') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td>
                                @if ($r->created_at)
                                    <time class="au-time" datetime="{{ $r->created_at->format('Y-m-d\TH:i:s') }}" title="{{ $exact($r->created_at) }}">{{ $r->created_at->diffForHumans() }}</time>
                                    <span class="au-time-sub">{{ $exact($r->created_at) }}</span>
                                @endif
                            </td>
                            <td>
                                @if ($r->last_seen_at && $r->created_at && $r->last_seen_at->format('Y-m-d H:i') !== $r->created_at->format('Y-m-d H:i'))
                                    <time class="au-time" datetime="{{ $r->last_seen_at->format('Y-m-d\TH:i:s') }}" title="{{ $exact($r->last_seen_at) }}">{{ $r->last_seen_at->diffForHumans() }}</time>
                                    <span class="au-time-sub">{{ $exact($r->last_seen_at) }}</span>
                                @elseif ($r->last_seen_at)
                                    <span class="au-muted">{{ __('Same time') }}</span>
                                @endif
                            </td>
                            <td><span class="au-user"><span class="au-avatar" aria-hidden="true">{{ $initials($r->user_name) }}</span><span class="au-user-name">{{ $r->user_name }}</span></span></td>
                            <td>
                                @if ($r->action === 'view')
                                    <span class="au-badge au-badge-neutral"><i class="glyphicon glyphicon-eye-open" aria-hidden="true"></i>{{ __('Viewed') }}</span>
                                @else
                                    <span class="au-badge au-badge-info"><i class="glyphicon glyphicon-download-alt" aria-hidden="true"></i>{{ __('Exported') }}</span>
                                    @if ($r->detail)<span class="au-detail">{{ $r->detail }}</span>@endif
                                @endif
                            </td>
                            <td>
                                @if ($r->conversation_id)
                                    <a href="{{ url('/conversation/' . (int) $r->conversation_id) }}">#{{ $r->conversation_number }}</a>
                                @endif
                            </td>
                            <td><div class="au-email" title="{{ $r->customer_email }}">{{ $r->customer_email }}</div></td>
                            <td class="au-n">{{ $r->view_count }}</td>
                            <td class="au-ip">{{ $r->ip }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="au-empty">
                <i class="glyphicon glyphicon-search" aria-hidden="true"></i>
                @if ($filtered)
                    <strong>{{ __('No rows match.') }}</strong>
                    {{ __('Try fewer filters, or') }} <a href="{{ route('audit.log') }}">{{ __('clear them') }}</a>.
                @else
                    <strong>{{ __('Nothing recorded yet') }}</strong>
                    {{ __('Rows appear here as soon as someone opens a conversation.') }}
                @endif
            </div>
        @endif
    </div>
    @if ($rows->lastPage() > 1)
        <div class="au-pager">
            <span class="au-count">{{ __('Showing :from to :to of :total', ['from' => $rows->firstItem(), 'to' => $rows->lastItem(), 'total' => $rows->total()]) }}</span>
            {{ $rows->links() }}
        </div>
    @endif

    <section class="au-section" aria-labelledby="au-keep-title">
        <div class="au-panel">
            <h2 class="au-h" id="au-keep-title">{{ __('How long to keep access log rows') }}</h2>
            <form method="POST" action="{{ route('audit.log.settings') }}" class="au-setting au-setting-form">
                {{ csrf_field() }}
                <label for="au-days" class="sr-only">{{ __('Days to keep access log rows') }}</label>
                <span>{{ __('Keep rows for') }}</span>
                <input type="number" name="log_retention_days" id="au-days" min="{{ $min_days }}" class="form-control input-sm" value="{{ $log_days }}" aria-describedby="au-days-help">
                <span>{{ __('days') }}</span>
                <button type="submit" class="btn btn-default btn-sm" id="au-days-save">{{ __('Save') }}</button>
            </form>
            <p class="au-help" id="au-days-help">{{ __('At least :min days. Older rows are deleted by the daily audit:prune task. Purge records are never deleted.', ['min' => $min_days]) }}</p>
        </div>
    </section>
</div>
@endsection
