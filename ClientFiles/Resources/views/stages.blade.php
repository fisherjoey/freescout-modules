{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Client file stages'))

@section('content')
@include('clientfiles::partials.style')
@php
    $in_use = $in_use ?? collect();
    $mode_help = [
        'pool' => '',
        'named' => __('Every file goes to the person you pick.'),
        'round_robin' => __('Files go to the people you tick, one after another.'),
        'least_loaded' => __('Each file goes to the ticked person who has the fewest open files.'),
    ];
@endphp
<div class="container cf-admin cf-ui">
    <h1>{{ __('Stages') }}</h1>
    <p class="cf-lead">{{ __('Files move through these stages from top to bottom. When a file enters a stage, or opens at the first stage, the stage\'s assignment picks its owner. The final stage completes the file.') }}</p>
    <p class="cf-muted cf-small" style="max-width:70ch">{{ __('Round robin and least loaded skip people who are disabled or cannot open the file\'s conversations. If nobody is left, the file stays in the pool and its history says so.') }}</p>
    <p class="cf-muted cf-small" style="max-width:70ch" id="cf-prefer-help"><strong>{{ __('Last year\'s preparer') }}:</strong> {{ __('Gives the file to whoever had this client\'s previous file at this stage, if they can still take it.') }}</p>
    @php
        $due_rule = $due_rule ?? null;
        $months = [];
        for ($m = 1; $m <= 12; $m++) { $months[$m] = \Carbon\Carbon::createFromDate(2023, $m, 1)->format('F'); }
        $preview = \Modules\ClientFiles\Services\DueDates::defaultDate();
    @endphp
    <form method="POST" action="{{ route('clientfiles.settings.due') }}" class="cf-setting cf-due-default">
        {{ csrf_field() }}
        <h2 id="cf-due-default-title">{{ __('Default due date for new files') }}</h2>
        <p>{{ __('Each new file gets this due date. Staff can change it on any file. The date is this year, or next year once the day has passed.') }}</p>
        <div class="cf-setting-row" role="radiogroup" aria-labelledby="cf-due-default-title">
            <label><input type="radio" name="due_default" value="none" @if (!$due_rule) checked @endif> {{ __('No due date') }}</label>
            <label><input type="radio" name="due_default" value="fixed" @if ($due_rule) checked @endif> {{ __('Due on') }}</label>
            <label class="cf-sr" for="cf-due-month">{{ __('Month') }}</label>
            <select class="form-control" id="cf-due-month" name="due_month">
                @foreach ($months as $m => $name)<option value="{{ $m }}" @if (($due_rule[0] ?? 4) == $m) selected @endif>{{ __($name) }}</option>@endforeach
            </select>
            <label class="cf-sr" for="cf-due-day">{{ __('Day') }}</label>
            <select class="form-control" id="cf-due-day" name="due_day">
                @for ($d = 1; $d <= 31; $d++)<option value="{{ $d }}" @if (($due_rule[1] ?? 30) == $d) selected @endif>{{ $d }}</option>@endfor
            </select>
            <button class="btn btn-default btn-sm">{{ __('Save default') }}</button>
            <span class="cf-help">@if ($preview){{ __('A file opened today is due :date.', ['date' => $preview->format('F j, Y')]) }}@else{{ __('New files start without a due date.') }}@endif</span>
        </div>
    </form>
    <form method="POST" action="{{ route('clientfiles.stages.save') }}" class="cf-stages-form">
        {{ csrf_field() }}
        <div class="cf-stage-cols" aria-hidden="true">
            <span></span><span>{{ __('Name') }}</span><span>{{ __('Assignment') }}</span><span>{{ __('Who gets the file') }}</span><span>{{ __('Options') }}</span>
        </div>
        @foreach ($stages->concat([null]) as $i => $s)
        @php
            $mode = $s ? $s->mode() : 'pool';
            $list = $s ? $s->userIds() : [];
            $used = $s ? (int) ($in_use[$s->id] ?? 0) : 0;
            $rid = 'cf-st-' . $i;
        @endphp
        <div class="cf-stage-row @if (!$s) is-new @endif" data-mode="{{ $mode }}">
            <div class="cf-stage-num" aria-hidden="true">{{ $s ? $i + 1 : '+' }}</div>
            <div class="cf-stage-main">
                @if ($s)<input type="hidden" name="stages[{{ $i }}][id]" value="{{ $s->id }}">@endif
                <label class="cf-sr" for="{{ $rid }}-name">{{ $s ? __('Name of stage :n', ['n' => $i + 1]) : __('Name of a new stage') }}</label>
                <input class="form-control" id="{{ $rid }}-name" name="stages[{{ $i }}][name]" value="{{ $s ? $s->name : '' }}" @if (!$s) placeholder="{{ __('Add a stage: type its name') }}" @endif maxlength="100">
            </div>
            <div class="cf-stage-main">
                <label class="cf-sr" for="{{ $rid }}-mode">{{ __('Assignment') }}</label>
                <select class="form-control cf-mode" id="{{ $rid }}-mode" name="stages[{{ $i }}][assign_mode]" aria-describedby="{{ $rid }}-help">
                    @foreach (\Modules\ClientFiles\Entities\Stage::$modes as $value => $label)
                        <option value="{{ $value }}" @if ($mode === $value) selected @endif>{{ __($label) }}</option>
                    @endforeach
                </select>
                <div class="cf-mode-help" id="{{ $rid }}-help" @if (!$mode_help[$mode]) hidden @endif>{{ $mode_help[$mode] }}</div>
            </div>
            <div class="cf-stage-main">
                <label class="cf-sr" for="{{ $rid }}-named">{{ __('Person') }}</label>
                <select class="form-control cf-named" id="{{ $rid }}-named" name="stages[{{ $i }}][owner_user_id]" @if ($mode !== 'named') style="display:none" @endif>
                    <option value="">{{ __('Pick a person') }}</option>
                    @foreach ($users as $u)<option value="{{ $u->id }}" @if ($s && $s->owner_user_id == $u->id) selected @endif>{{ $u->getFullName() }}@if ($u->status != \App\User::STATUS_ACTIVE) ({{ __('disabled') }})@endif</option>@endforeach
                </select>
                <input type="hidden" name="stages[{{ $i }}][users][]" value="">
                <div class="cf-list" role="group" aria-label="{{ __('People who take turns') }}" @if (!in_array($mode, ['round_robin', 'least_loaded'])) style="display:none" @endif>
                    <div class="cf-people">
                    @foreach ($users as $u)
                        <label class="cf-pick"><input type="checkbox" name="stages[{{ $i }}][users][]" value="{{ $u->id }}" @if (in_array((int) $u->id, $list, true)) checked @endif> {{ $u->getFullName() }}@if ($u->status != \App\User::STATUS_ACTIVE) <span class="cf-muted">({{ __('disabled') }})</span>@endif</label>
                    @endforeach
                    </div>
                    <div class="cf-mode-help cf-list-empty" @if ($list) hidden @endif>{{ __('Tick at least one person, or files here stay in the pool.') }}</div>
                </div>
                <div class="cf-pool-note" @if ($mode !== 'pool') style="display:none" @endif>{{ __('Nobody owns the file until someone clicks Take file.') }}</div>
            </div>
            <div class="cf-opts">
                <label><input type="checkbox" name="stages[{{ $i }}][is_final]" value="1" @if ($s && $s->is_final) checked @endif> {{ __('Final stage') }}</label>
                <label title="{{ __('Prefer the person who handled this client\'s previous file at this stage') }}"><input type="checkbox" name="stages[{{ $i }}][prefer_previous_owner]" value="1" aria-describedby="cf-prefer-help" @if ($s && $s->prefer_previous_owner) checked @endif> {{ __('Last year\'s preparer') }}</label>
                @if ($s)
                    @if ($used)
                        <div class="cf-in-use"><span class="glyphicon glyphicon-lock" aria-hidden="true"></span> {{ $used == 1 ? __('1 file is here, so it cannot be deleted') : __(':n files are here, so it cannot be deleted', ['n' => $used]) }}</div>
                    @else
                        <label><input type="checkbox" class="cf-del" name="stages[{{ $i }}][delete]" value="1"> {{ __('Delete') }}</label>
                        <div class="cf-delete-note" hidden>{{ __('Deleted when you save') }}</div>
                    @endif
                @endif
            </div>
        </div>
        @endforeach
        <div class="cf-savebar">
            <button class="btn btn-primary">{{ __('Save stages') }}</button>
            <a href="{{ route('clientfiles.board') }}" class="btn btn-link">{{ __('Back to the board') }}</a>
            <span class="cf-help cf-dirty" aria-live="polite"></span>
        </div>
    </form>
</div>
@php $cf_s = ['help' => $mode_help, 'dirty' => __('You have changes that are not saved yet.')]; @endphp
<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    var form = document.querySelector('.cf-stages-form');
    var T = @json($cf_s);
    var rows = form.querySelectorAll('.cf-stage-row');
    function sync(row) {
        var mode = row.querySelector('.cf-mode').value;
        row.setAttribute('data-mode', mode);
        row.querySelector('.cf-named').style.display = mode === 'named' ? '' : 'none';
        row.querySelector('.cf-list').style.display = (mode === 'round_robin' || mode === 'least_loaded') ? '' : 'none';
        row.querySelector('.cf-pool-note').style.display = mode === 'pool' ? '' : 'none';
        var help = row.querySelector('.cf-mode-help');
        help.textContent = T.help[mode] || '';
        help.hidden = !T.help[mode];
        row.querySelector('.cf-list-empty').hidden = !!row.querySelector('.cf-list input:checked');
        var del = row.querySelector('.cf-del');
        if (del) {
            row.classList.toggle('is-deleting', del.checked);
            row.querySelector('.cf-delete-note').hidden = !del.checked;
        }
    }
    for (var i = 0; i < rows.length; i++) {
        (function (row) { row.addEventListener('change', function () { sync(row); }); })(rows[i]);
    }
    var dirty = form.querySelector('.cf-dirty');
    form.addEventListener('input', function () { dirty.textContent = T.dirty; });
    form.addEventListener('change', function () { dirty.textContent = T.dirty; });
})();
</script>
<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    // Picking a month or day means "Due on".
    var box = document.querySelector('.cf-due-default');
    if (!box) { return; }
    var fixed = box.querySelector('input[value="fixed"]');
    ['#cf-due-month', '#cf-due-day'].forEach(function (s) {
        box.querySelector(s).addEventListener('change', function () { fixed.checked = true; });
    });
})();
</script>
@endsection
