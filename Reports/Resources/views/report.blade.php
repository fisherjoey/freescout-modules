{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Reports') . ': ' . __($title))

@section('stylesheets')
    @parent
    @include('reports::partials.styles')
@endsection

@php
    $from = $filters->from;
    $to = $filters->to;
    $dayCount = $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
    if ($from->isSameDay($to)) {
        $rangeText = $from->format('l, F j, Y');
    } elseif ($from->year === $to->year) {
        $rangeText = __(':from to :to', ['from' => $from->format('F j'), 'to' => $to->format('F j, Y')]);
    } else {
        $rangeText = __(':from to :to', ['from' => $from->format('F j, Y'), 'to' => $to->format('F j, Y')]);
    }
    $csvLabels = [
        'volume' => __('Download daily numbers (CSV)'),
        'response' => __('Download response times (CSV)'),
        'workload' => __('Download workload (CSV)'),
        'customers' => __('Download customer list (CSV)'),
        'stages' => __('Download time in stages (CSV)'),
        'capacity' => __('Download capacity (CSV)'),
    ];
    $fileReport = in_array($report, ['clientfiles', 'stages', 'capacity', 'duedates'], true);
    $snapshot = in_array($report, ['clientfiles', 'duedates'], true);
    $jsText = function ($s) {
        return json_encode((string) $s, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    };
@endphp

@section('content')
<div class="container reports-page rp">
    <h1 class="rp-page-title">{{ __('Reports') }}</h1>

    <ul class="nav nav-tabs rp-tabs">
        @foreach ($tabs as $key => $label)
            <li class="{{ $key === $report ? 'active' : '' }}"><a href="{{ route('reports.show', array_merge(['report' => $key], $filters->query())) }}" @if ($key === $report) aria-current="page" @endif>{{ __($label) }}</a></li>
        @endforeach
    </ul>

    <form method="GET" action="{{ route('reports.show', ['report' => $report]) }}" class="rp-filters reports-filters" id="rp-filters">
        @if ($report === 'clientfiles')
            @foreach ($filters->query() as $k => $v)
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
            @endforeach
            <div class="rp-field">
                <label for="rp-stuck" class="rp-label">{{ __('Count a file as stuck after') }}</label>
                <div class="rp-inline">
                    <input type="number" min="1" max="365" name="stuck_days" id="rp-stuck" class="form-control input-sm rp-num" value="{{ $filters->stuckDays }}" aria-describedby="rp-stuck-unit">
                    <span id="rp-stuck-unit">{{ __('days in the same stage') }}</span>
                </div>
            </div>
        @elseif ($report === 'duedates')
            <div class="rp-field rp-field-mailbox">
                <label for="rp-mailbox" class="rp-label">{{ __('Mailbox') }}</label>
                <select name="mailbox" id="rp-mailbox" class="form-control input-sm" aria-describedby="rp-mailbox-help">
                    <option value="">{{ __('All my mailboxes') }}</option>
                    @foreach ($mailboxes as $mb)
                        <option value="{{ $mb->id }}" @if ($filters->mailboxId === (int) $mb->id) selected @endif>{{ $mb->name }}</option>
                    @endforeach
                </select>
            </div>
            <p class="rp-field-help" id="rp-mailbox-help">{{ __('Picking a mailbox shows only files with a conversation in it.') }}</p>
        @else
            <fieldset class="rp-field rp-period">
                <legend class="rp-label">{{ __('Period') }}</legend>
                <div class="rp-seg">
                    @foreach ($presets as $key => $label)
                        <input type="radio" name="preset" value="{{ $key }}" id="rp-preset-{{ $key }}" class="rp-seg-input" @if ($filters->preset === $key) checked @endif
                            @if (isset($presetRanges[$key])) data-from="{{ $presetRanges[$key]['from'] }}" data-to="{{ $presetRanges[$key]['to'] }}" @endif>
                        <label for="rp-preset-{{ $key }}" class="rp-seg-btn">{{ __($label) }}</label>
                    @endforeach
                </div>
            </fieldset>
            <div class="rp-field">
                <label for="rp-from" class="rp-label">{{ __('From') }}</label>
                <input type="date" name="from" id="rp-from" class="form-control input-sm rp-date" value="{{ $filters->from->format('Y-m-d') }}">
            </div>
            <div class="rp-field">
                <label for="rp-to" class="rp-label">{{ __('To') }}</label>
                <input type="date" name="to" id="rp-to" class="form-control input-sm rp-date" value="{{ $filters->to->format('Y-m-d') }}">
            </div>
            @if ($report === 'capacity' && !empty($data['stages']))
                <div class="rp-field">
                    <label for="rp-stage" class="rp-label">{{ __('Peak weeks: files entering') }}</label>
                    <select name="stage" id="rp-stage" class="form-control input-sm">
                        @foreach ($data['stages'] as $st)
                            <option value="{{ $st['id'] }}" @if ($data['peak']['stage'] && $data['peak']['stage']['id'] === $st['id']) selected @endif>{{ $st['name'] }}</option>
                        @endforeach
                    </select>
                </div>
            @elseif (!$fileReport)
            <div class="rp-field rp-field-mailbox">
                <label for="rp-mailbox" class="rp-label">{{ __('Mailbox') }}</label>
                <select name="mailbox" id="rp-mailbox" class="form-control input-sm">
                    <option value="">{{ __('All my mailboxes') }}</option>
                    @foreach ($mailboxes as $mb)
                        <option value="{{ $mb->id }}" @if ($filters->mailboxId === (int) $mb->id) selected @endif>{{ $mb->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
        @endif
        <div class="rp-field rp-submit">
            <button type="submit" class="btn btn-primary btn-sm" id="rp-show">{{ __('Show report') }}</button>
            <span class="rp-pending" id="rp-pending" aria-live="polite"></span>
        </div>
    </form>

    @if ($filters->invalidDates)
        <div class="rp-callout rp-callout-warn" role="status">
            <i class="glyphicon glyphicon-exclamation-sign" aria-hidden="true"></i>
            <span>{{ __('The custom dates were not valid, so the last 30 days are shown.') }}</span>
        </div>
    @endif

    <div class="rp-head">
        <div class="rp-head-text">
            <h2 class="rp-title">{{ __($title) }}</h2>
            @if (!$snapshot)
                <p class="rp-range">
                    <strong>{{ $rangeText }}</strong>
                    <span class="rp-muted">({{ $dayCount === 1 ? __('1 day') : __(':n days', ['n' => $dayCount]) }})</span>
                </p>
                <p class="rp-scope">
                    @if ($fileReport)
                        {{ __('Client files are not tied to a mailbox, so this report covers all of them.') }}
                    @elseif ($filters->mailboxId)
                        {{ __('Mailbox: :name.', ['name' => (string) optional($mailboxes->firstWhere('id', $filters->mailboxId))->name]) }}
                    @else
                        {{ __('All mailboxes you can access (:n).', ['n' => count($filters->allowedMailboxIds)]) }}
                    @endif
                    {{ __('Days run from midnight to midnight, :tz time.', ['tz' => $filters->tz]) }}
                </p>
            @elseif ($report === 'duedates')
                <p class="rp-range"><strong>{{ __('Right now') }}</strong>@if (!empty($data['today'])) <span class="rp-muted">({{ __('today is :day', ['day' => \Carbon\Carbon::parse($data['today'])->format('l, F j, Y')]) }})</span>@endif</p>
                <p class="rp-scope">
                    {{ __('Open client files that are not in a final stage.') }}
                    @if ($filters->mailboxId)
                        {{ __('Only files with a conversation in :name.', ['name' => (string) optional($mailboxes->firstWhere('id', $filters->mailboxId))->name]) }}
                    @endif
                </p>
            @else
                <p class="rp-range"><strong>{{ __('Right now') }}</strong></p>
                <p class="rp-scope">{{ __('A snapshot of open client files. Client files are not tied to a mailbox, so this report covers all of them.') }}</p>
            @endif
        </div>
        <div class="rp-head-actions">
            @if (isset($csvLabels[$report]))
                @include('reports::partials.csv_link', ['csvLabel' => $csvLabels[$report]])
            @endif
            <button type="button" class="btn btn-default btn-sm rp-print" id="rp-print"><i class="glyphicon glyphicon-print" aria-hidden="true"></i> {{ __('Print') }}</button>
        </div>
    </div>

    @if (!$fileReport && $filters->onlyAssignedUserId !== null)
        <div class="rp-callout rp-callout-info">
            <i class="glyphicon glyphicon-info-sign" aria-hidden="true"></i>
            <span>{{ __('Your account can see only assigned conversations, so these numbers cover only conversations assigned to you or started by you.') }}</span>
        </div>
    @endif

    @if ($summary)
        @include('reports::partials.summary')
    @endif

    <div class="rp-body">
        @include('reports::partials.' . $report)
    </div>
</div>
@endsection

@section('javascript')
    @parent
    (function () {
        var form = document.getElementById('rp-filters');
        if (!form) { return; }
        var from = document.getElementById('rp-from');
        var to = document.getElementById('rp-to');
        var custom = document.getElementById('rp-preset-custom');
        var pending = document.getElementById('rp-pending');
        var changed = function () {
            if (pending) { pending.textContent = {!! $jsText(__('Press Show report to update the numbers.')) !!}; }
        };
        Array.prototype.forEach.call(form.querySelectorAll('.rp-seg-input'), function (radio) {
            radio.addEventListener('change', function () {
                if (radio.checked && radio.getAttribute('data-from') && from && to) {
                    from.value = radio.getAttribute('data-from');
                    to.value = radio.getAttribute('data-to');
                }
                changed();
            });
        });
        [from, to].forEach(function (el) {
            if (!el) { return; }
            el.addEventListener('change', function () {
                if (custom) { custom.checked = true; }
                changed();
            });
        });
        Array.prototype.forEach.call(form.querySelectorAll('select, input[type=number]'), function (el) {
            el.addEventListener('change', changed);
            el.addEventListener('input', changed);
        });
        var print = document.getElementById('rp-print');
        if (print) { print.addEventListener('click', function () { window.print(); }); }
    })();
@endsection
