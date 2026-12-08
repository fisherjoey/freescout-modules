{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $items = $items ?? collect();
    $household = $household ?? null;
    $locked = $locked ?? false;
    $n_out = $items->where('status', 'outstanding')->count();
    $n_got = $items->where('status', 'received')->count();
    $me = auth()->user();
    $cf = \Modules\ClientFiles\Http\Controllers\ClientFilesController::class;
@endphp
@include('clientfiles::partials.style')
<div class="cf-bar cf-ui" aria-label="{{ __('Client file') }}" role="region">
@if ($locked)
    <div class="cf-bar-row cf-locked">
        <span class="glyphicon glyphicon-lock" aria-hidden="true"></span>
        <span>{{ __('This conversation is in a client file you cannot open, because the file also holds conversations you do not have access to.') }}</span>
    </div>
@elseif ($file)
    @php
        $stage_list = $stages->values();
        $pos = $stage_list->search(function ($s) use ($file) { return $s->id == $file->stage_id; });
        $n = $file->conversationIds()->count();
        $mine = $file->owner_user_id && $file->owner_user_id == optional($me)->id;
        $events = $file->events();
        $statuses = \Modules\ClientFiles\Services\Checklist::$statuses;
    @endphp
    <div class="cf-bar-row cf-bar-head">
        <span class="cf-file-id">
            <span class="glyphicon glyphicon-folder-open" aria-hidden="true"></span>
            @if ($files->count() > 1)
                <label class="cf-sr" for="cf-file-pick-{{ $conversation->id }}">{{ __('File for this conversation') }}</label>
                <select class="cf-file-pick" id="cf-file-pick-{{ $conversation->id }}" data-current="{{ $file->id }}" title="{{ __('Move this conversation to another file') }}">
                    @foreach ($files as $f)
                        <option value="{{ $f->id }}" @if ($f->id == $file->id) selected @endif>{{ $f->label }}@if ($f->customer_id != $conversation->customer_id) ({{ optional($f->customer)->getFullName(true) ?: __('Customer #:id', ['id' => $f->customer_id]) }})@endif @if ($f->closed_at) ({{ __('completed') }})@endif</option>
                    @endforeach
                </select>
            @else
                <span class="cf-file-name" title="{{ $file->label }}">{{ $file->label }}</span>
            @endif
        </span>
        @if ($household)<span class="cf-chip cf-chip-outline cf-household" title="{{ __('Household: :name', ['name' => $household->name]) }}"><span class="glyphicon glyphicon-home" aria-hidden="true"></span><span class="cf-sr">{{ __('Household') }}: </span><span class="cf-chip-text">{{ $household->name }}</span></span>@endif
        @if ($file->closed_at)<span class="cf-chip cf-chip-green"><span class="glyphicon glyphicon-ok" aria-hidden="true"></span>{{ __('Completed :date', ['date' => $file->closed_at->format('M j')]) }}</span>@endif
        <span class="cf-muted cf-small">{{ $n }} {{ $n == 1 ? __('conversation') : __('conversations') }}</span>
        <button type="button" class="cf-link-btn cf-new" aria-expanded="false" aria-controls="cf-new-form-{{ $conversation->id }}" title="{{ __('Start a new file for this customer and move this conversation into it') }}"><span class="glyphicon glyphicon-plus" aria-hidden="true" style="font-size:10px;top:0"></span> {{ __('New file') }}</button>
        <span class="cf-bar-push">
            @if ($file->owner)
                <span class="cf-owner" title="{{ __('Owner') }}">
                    <span class="cf-avatar" aria-hidden="true">{{ $cf::initials($file->owner->getFullName()) }}</span>
                    <span class="cf-owner-name"><span class="cf-sr">{{ __('Owner') }}: </span>{{ $file->owner->getFullName() }}@if ($mine) <span class="cf-muted" style="font-weight:400">({{ __('you') }})</span>@endif</span>
                </span>
                @php $away = $away ?? []; @endphp
                @if (isset($away[$file->owner_user_id]))<span class="cf-chip cf-chip-amber cf-away-chip"><span class="glyphicon glyphicon-plane" aria-hidden="true"></span>{{ \Modules\ClientFiles\Services\Away::untilText($away[$file->owner_user_id]) }}</span>@endif

            @else
                <span class="cf-owner cf-owner-none">
                    <span class="cf-avatar cf-avatar-none" aria-hidden="true"><span class="glyphicon glyphicon-user"></span></span>
                    <span class="cf-owner-name">{{ __('Unassigned (pool)') }}</span>
                </span>
            @endif
            @if (!$mine)
                <button type="button" class="btn btn-primary btn-sm btn-take cf-take" data-had-owner="{{ $file->owner_user_id ? 1 : 0 }}" title="{{ __('Make yourself the owner. Every conversation in the file is assigned to you.') }}">{{ __('Take file') }}</button>
            @else
                <button type="button" class="btn btn-default btn-sm btn-take cf-release" title="{{ __('Give the file back to the pool so someone else can take it') }}">{{ __('Release') }}</button>
            @endif
        </span>
    </div>
    <form class="cf-new-form" id="cf-new-form-{{ $conversation->id }}" hidden>
        <label for="cf-new-label-{{ $conversation->id }}" class="cf-field-label" style="margin:0">{{ __('Name for the new file') }}</label>
        <input type="text" class="form-control input-sm cf-new-label" id="cf-new-label-{{ $conversation->id }}" maxlength="150" value="{{ date('Y') }} {{ __('file') }}">
        <button type="submit" class="btn btn-primary btn-sm">{{ __('Create file') }}</button>
        <button type="button" class="btn btn-link btn-sm cf-new-cancel">{{ __('Cancel') }}</button>
        <span class="cf-muted cf-small">{{ __('This conversation moves into the new file.') }}</span>
    </form>
    <div class="cf-bar-row cf-bar-stage">
        <label class="cf-field-label" for="cf-stage-{{ $conversation->id }}" style="margin:0">{{ __('Stage') }}</label>
        <select class="cf-stage" id="cf-stage-{{ $conversation->id }}" data-current="{{ $file->stage_id }}">
            @foreach ($stages as $s)
                <option value="{{ $s->id }}" @if ($s->id == $file->stage_id) selected @endif>{{ $s->name }}</option>
            @endforeach
        </select>
        @if ($stage_list->count())
            <span class="cf-steps" aria-hidden="true">
                @foreach ($stage_list as $i => $s)
                    <span class="cf-step @if ($pos !== false && $i < $pos) is-done @elseif ($pos === $i) is-current @endif" title="{{ $s->name }}"></span>
                @endforeach
            </span>
            @if ($pos !== false)
                <span class="cf-step-text">{{ __('Stage :n of :total', ['n' => $pos + 1, 'total' => $stage_list->count()]) }}</span>
            @endif
        @endif
    </div>
    @php
        $DD = \Modules\ClientFiles\Services\DueDates::class;
        $due = $DD::dateOf($file);
        $due_state = $DD::state($file);
        $due_icons = ['none' => 'glyphicon-calendar', 'ok' => 'glyphicon-ok', 'soon' => 'glyphicon-time', 'late' => 'glyphicon-exclamation-sign'];
        $today = $DD::today();
    @endphp
    <div class="cf-bar-row cf-bar-meta">
        <span class="cf-due" data-state="{{ $due_state }}">
            <label class="cf-field-label" for="cf-due-{{ $conversation->id }}" style="margin:0">{{ __('Due') }}</label>
            <input type="date" class="form-control input-sm cf-due-input" id="cf-due-{{ $conversation->id }}" value="{{ $due ? $due->format('Y-m-d') : '' }}" data-current="{{ $due ? $due->format('Y-m-d') : '' }}" min="{{ $today->copy()->subYears($DD::RANGE_YEARS)->format('Y-m-d') }}" max="{{ $today->copy()->addYears($DD::RANGE_YEARS)->format('Y-m-d') }}" aria-describedby="cf-due-state-{{ $conversation->id }}">
            <button type="button" class="cf-link-btn cf-due-clear" @if (!$due) hidden @endif>{{ __('Clear') }}</button>
            <span class="cf-chip {{ $DD::chipClass($due_state) }} cf-due-state" id="cf-due-state-{{ $conversation->id }}" @if ($due) title="{{ __('Due :date', ['date' => $due->format('M j, Y')]) }}" @endif><span class="glyphicon {{ $due_icons[$due_state] }}" aria-hidden="true"></span>{{ $DD::label($file) }}</span>
        </span>
        @php $templates = $templates ?? collect(); @endphp
        @if ($templates->count())
        <span class="cf-type">
            <label class="cf-field-label" for="cf-type-{{ $conversation->id }}" style="margin:0">{{ __('Return type') }}</label>
            <select class="cf-type-pick" id="cf-type-{{ $conversation->id }}" data-current="{{ $file->template_id }}" title="{{ __('Choosing a type adds its checklist items. Work already done is never removed.') }}">
                @if (!$file->template_id || !$templates->firstWhere('id', $file->template_id))<option value="" selected>{{ __('Not set') }}</option>@endif
                @foreach ($templates as $t)
                    <option value="{{ $t->id }}" @if ($t->id == $file->template_id) selected @endif>{{ $t->name }}</option>
                @endforeach
            </select>
        </span>
        @endif
        @if ($file->away_id && ($cover = \Modules\ClientFiles\Services\Away::find($file->away_id)) && !$cover->ended_at)
            <span class="cf-muted cf-small cf-cover"><span class="glyphicon glyphicon-plane" aria-hidden="true"></span> {{ __('Covering for :name', ['name' => optional(\App\User::find($cover->user_id))->getFullName()]) }}, {{ __('until :date', ['date' => \Carbon\Carbon::parse($cover->ends_on)->format('M j')]) }}</span>
        @endif
    </div>
    <details class="cf-checklist">
        <summary>
            <span class="cf-chev" aria-hidden="true">&#9654;</span>
            <span class="cf-sum-title">{{ __('Checklist') }}</span>
            @if ($items->count())
                <span class="cf-meter" aria-hidden="true">@foreach ($items as $it)<span class="is-{{ $it->status }}"></span>@endforeach</span>
                <span class="cf-check-count">{{ __(':got of :total received', ['got' => $n_got, 'total' => $items->count()]) }}</span>
                @if ($n_out)
                    <span class="cf-chip cf-chip-amber cf-check-summary">{{ $n_out }} {{ __('outstanding') }}</span>
                @else
                    <span class="cf-chip cf-chip-green cf-check-summary"><span class="glyphicon glyphicon-ok" aria-hidden="true"></span>{{ __('Nothing outstanding') }}</span>
                @endif
            @else
                <span class="cf-muted cf-check-count">{{ __('No items yet') }}</span>
            @endif
            @if ($file->waiting_since)
                @php $dw = $file->daysWaiting(); @endphp
                <span class="cf-sum-push"><span class="cf-chip {{ $dw >= 5 ? 'cf-chip-red' : 'cf-chip-amber' }} cf-waiting-label" title="{{ __('Since :date', ['date' => $file->waiting_since->format('M j')]) }}"><span class="glyphicon glyphicon-time" aria-hidden="true"></span>{{ __('Waiting on client') }} {{ $dw == 0 ? __('since today') : $dw . ' ' . ($dw == 1 ? __('day') : __('days')) }}</span></span>
            @endif
        </summary>
        <div class="cf-panel">
            @if (!$items->count())
                <p class="cf-empty-note cf-items-empty">{{ __('No documents on this checklist yet. Add the ones you need from the client below.') }}</p>
            @endif
            <ul class="cf-items">
            @foreach ($items as $it)
                <li class="cf-item is-{{ $it->status }}" data-item="{{ $it->id }}" data-name="{{ $it->name }}">
                    <span class="cf-item-icon" aria-hidden="true"><span class="glyphicon {{ $it->status === 'received' ? 'glyphicon-ok' : ($it->status === 'not_needed' ? 'glyphicon-minus' : 'glyphicon-time') }}"></span></span>
                    <span class="cf-item-label">{{ $it->name }}</span>
                    <span class="cf-item-who">@if ($it->status_at){{ optional(\App\User::find($it->status_user_id))->getFullName() }}, {{ \Carbon\Carbon::parse($it->status_at)->format('M j') }}@endif</span>
                    <span class="cf-seg" role="group" aria-label="{{ __('Status of :item', ['item' => $it->name]) }}">
                        @foreach ($statuses as $value => $label)
                            <button type="button" class="cf-seg-btn cf-item-status" data-status="{{ $value }}" aria-pressed="{{ $it->status === $value ? 'true' : 'false' }}">{{ __($label) }}</button>
                        @endforeach
                    </span>
                    <button type="button" class="cf-icon-btn cf-item-remove" aria-label="{{ __('Remove :item from the checklist', ['item' => $it->name]) }}" title="{{ __('Remove this item') }}"><span class="glyphicon glyphicon-trash" aria-hidden="true"></span></button>
                </li>
            @endforeach
            </ul>
            <form class="cf-add">
                <label class="cf-sr" for="cf-item-name-{{ $conversation->id }}">{{ __('New checklist item') }}</label>
                <input type="text" class="form-control input-sm cf-item-name" id="cf-item-name-{{ $conversation->id }}" maxlength="150" placeholder="{{ __('Add an item, for example RRSP receipts') }}">
                <button type="submit" class="btn btn-default btn-sm cf-item-add">{{ __('Add item') }}</button>
            </form>
            <div class="cf-actions">
                @if ($file->waiting_since)
                    <button type="button" class="btn btn-default btn-sm cf-waiting" data-on="0" title="{{ __('Since :date', ['date' => $file->waiting_since->format('M j')]) }}"><span class="glyphicon glyphicon-time" aria-hidden="true"></span> {{ __('Stop waiting on client') }}</button>
                @else
                    <button type="button" class="btn btn-default btn-sm cf-waiting" data-on="1"><span class="glyphicon glyphicon-time" aria-hidden="true"></span> {{ __('Waiting on client') }}</button>
                @endif
                <button type="button" class="btn btn-default btn-sm cf-reminder" @if (!$n_out) disabled @endif><span class="glyphicon glyphicon-envelope" aria-hidden="true"></span> {{ __('Draft reminder') }}</button>
                <span class="cf-help cf-reminder-help">{{ $n_out ? __('Saves a draft reply that lists the outstanding items. Nothing is sent.') : __('Nothing is outstanding, so there is nothing to remind the client about.') }}</span>
            </div>
            <div class="cf-reminder-text" hidden>
                <div class="cf-muted cf-small cf-reminder-reason"></div>
                <label class="cf-sr" for="cf-reminder-copy-{{ $conversation->id }}">{{ __('Reminder text') }}</label>
                <textarea readonly rows="8" class="form-control" id="cf-reminder-copy-{{ $conversation->id }}"></textarea>
                <button type="button" class="btn btn-default btn-sm cf-reminder-copy"><span class="glyphicon glyphicon-copy" aria-hidden="true"></span> {{ __('Copy text') }}</button>
            </div>
        </div>
    </details>
    @if ($events->count())
    <details class="cf-activity">
        <summary>
            <span class="cf-chev" aria-hidden="true">&#9654;</span>
            <span class="cf-sum-title">{{ __('Activity') }}</span>
            @php $last = $events->first(); @endphp
            <span class="cf-latest cf-history">{{ \Carbon\Carbon::parse($last->created_at)->format('M j H:i') }}: {{ $last->text }}</span>
        </summary>
        <ol class="cf-events">
            @foreach ($events->take(10) as $e)
                <li><time datetime="{{ \Carbon\Carbon::parse($e->created_at)->toIso8601String() }}">{{ \Carbon\Carbon::parse($e->created_at)->format('M j H:i') }}</time><span>{{ $e->text }}</span></li>
            @endforeach
        </ol>
    </details>
    @endif
@else
    <div class="cf-bar-row cf-nofile">
        <span class="glyphicon glyphicon-folder-close" aria-hidden="true"></span>
        <span>{{ __('This conversation is not in a client file yet.') }}</span>
        <button type="button" class="btn btn-default btn-sm cf-new" aria-expanded="false" aria-controls="cf-new-form-{{ $conversation->id }}">{{ __('Open a file') }}</button>
    </div>
    <form class="cf-new-form" id="cf-new-form-{{ $conversation->id }}" hidden>
        <label for="cf-new-label-{{ $conversation->id }}" class="cf-field-label" style="margin:0">{{ __('Name for the new file') }}</label>
        <input type="text" class="form-control input-sm cf-new-label" id="cf-new-label-{{ $conversation->id }}" maxlength="150" value="{{ date('Y') }} {{ __('file') }}">
        <button type="submit" class="btn btn-primary btn-sm">{{ __('Create file') }}</button>
        <button type="button" class="btn btn-link btn-sm cf-new-cancel">{{ __('Cancel') }}</button>
    </form>
@endif
</div>
@if (!$locked)
@include('clientfiles::partials.ui-js')
@php $cf_l = [
        'moved_stage' => __('Moved to :stage.'),
        'moved_back' => __('Moved back to :stage.'),
        'undo' => __('Undo'),
        'took' => __('You took this file. Its conversations are assigned to you.'),
        'released' => __('File released to the pool.'),
        'moved_conv' => __('Conversation moved to :file.'),
        'moved_conv_back' => __('Conversation moved back.'),
        'opened' => __('New file ":file" opened. This conversation is in it now.'),
        'need_name' => __('Type a name for the new file.'),
        'added' => __('Added ":item" to the checklist.'),
        'removed' => __('Removed ":item" from the checklist.'),
        'waiting_on' => __('Marked as waiting on the client.'),
        'waiting_off' => __('No longer waiting on the client.'),
        'reminder' => __('Reminder saved as a draft reply. Nothing was sent.'),
        'copied' => __('Copied. Paste it into an email to the client.'),
        'status_saved' => __('":item" marked :status.'),
        'of_received' => __(':got of :total received'),
        'outstanding' => __('outstanding'),
        'nothing_out' => __('Nothing outstanding'),
        'help_out' => __('Saves a draft reply that lists the outstanding items. Nothing is sent.'),
        'help_none' => __('Nothing is outstanding, so there is nothing to remind the client about.'),
        'due_set' => __('Due date set to :date.'),
        'due_cleared' => __('Due date cleared.'),
        'due_back' => __('Due date put back.'),
]; @endphp
<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    var token = @json(csrf_token());
    var fileId = {{ $file ? (int) $file->id : 'null' }};
    var convId = {{ (int) $conversation->id }};
    var base = @json(url('/client-files'));
    var me = @json(optional($me)->getFullName());
    var L = @json($cf_l);
    var statusNames = @json(collect(\Modules\ClientFiles\Services\Checklist::$statuses)->map(function ($l) { return mb_strtolower(__($l)); }));
    function fmt(s, v) { return s.replace(/:(\w+)/g, function (m, k) { return v[k] !== undefined ? v[k] : m; }); }
    var bar = document.querySelector('.cf-bar');
    if (!bar || !window.CfUi) { return; }
    var q = function (s) { return bar.querySelector(s); };
    var qa = function (s) { return bar.querySelectorAll(s); };
    var ui = window.CfUi;

    // Message left by the previous action (with its undo), now that the page has reloaded.
    var undoers = {
        stage: function (u) { ui.send(base + '/' + u.file + '/stage', {stage_id: u.to}).then(function () { ui.reload(fmt(L.moved_back, {stage: u.name})); }).catch(ui.fail); },
        release: function (u) { ui.send(base + '/' + u.file + '/release').then(function () { ui.reload(L.released); }).catch(ui.fail); },
        take: function (u) { ui.send(base + '/' + u.file + '/take').then(function () { ui.reload(L.took); }).catch(ui.fail); },
        move: function (u) { ui.send(base + '/conversation/' + u.conv + '/move', {file_id: u.file}).then(function () { ui.reload(L.moved_conv_back); }).catch(ui.fail); },
        waiting: function (u) { ui.send(base + '/' + u.file + '/waiting', {on: '0'}).then(function () { ui.reload(L.waiting_off); }).catch(ui.fail); },
        due: function (u) { ui.send(base + '/' + u.file + '/due', {due_date: u.to}).then(function () { ui.reload(L.due_back); }).catch(ui.fail); }
    };
    var f = ui.pending();
    if (f) {
        var u = f.u;
        ui.toast(f.m, u && undoers[u.kind] ? {action: {label: L.undo, run: function () { undoers[u.kind](u); }}} : {});
    }

    // Stage
    var st = q('.cf-stage');
    if (st) { st.onchange = function () {
        var prev = st.getAttribute('data-current');
        var prevName = st.querySelector('option[value="' + prev + '"]').textContent;
        var name = st.options[st.selectedIndex].textContent;
        st.disabled = true;
        ui.send(base + '/' + fileId + '/stage', {stage_id: st.value})
            .then(function () { ui.reload(fmt(L.moved_stage, {stage: name}), {kind: 'stage', file: fileId, to: prev, name: prevName}); })
            .catch(function (e) { st.value = prev; st.disabled = false; ui.fail(e); });
    }; }

    // Owner
    var tk = q('.cf-take');
    if (tk) { tk.onclick = function () {
        tk.disabled = true;
        var hadOwner = tk.getAttribute('data-had-owner') === '1';
        ui.send(base + '/' + fileId + '/take')
            .then(function () { ui.reload(L.took, hadOwner ? null : {kind: 'release', file: fileId}); })
            .catch(function (e) { tk.disabled = false; ui.fail(e); });
    }; }
    var rl = q('.cf-release');
    if (rl) { rl.onclick = function () {
        rl.disabled = true;
        ui.send(base + '/' + fileId + '/release')
            .then(function () { ui.reload(L.released, {kind: 'take', file: fileId}); })
            .catch(function (e) { rl.disabled = false; ui.fail(e); });
    }; }

    // Moving this conversation to another file
    var fp = q('.cf-file-pick');
    if (fp) { fp.onchange = function () {
        var prev = fp.getAttribute('data-current');
        var label = fp.options[fp.selectedIndex].textContent.trim();
        fp.disabled = true;
        ui.send(base + '/conversation/' + convId + '/move', {file_id: fp.value})
            .then(function () { ui.reload(fmt(L.moved_conv, {file: label}), {kind: 'move', conv: convId, file: prev}); })
            .catch(function (e) { fp.value = prev; fp.disabled = false; ui.fail(e); });
    }; }

    // New file: a small inline form instead of a browser prompt.
    var form = q('.cf-new-form'), newBtn = q('.cf-new');
    function showNew(on) {
        form.hidden = !on;
        newBtn.setAttribute('aria-expanded', on ? 'true' : 'false');
        if (on) { var i = form.querySelector('.cf-new-label'); i.focus(); i.select(); } else { newBtn.focus(); }
    }
    if (form && newBtn) {
        newBtn.onclick = function () { showNew(form.hidden); };
        form.querySelector('.cf-new-cancel').onclick = function () { showNew(false); };
        form.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.preventDefault(); showNew(false); } });
        form.onsubmit = function (e) {
            e.preventDefault();
            var label = form.querySelector('.cf-new-label').value.trim();
            if (!label) { ui.toast(L.need_name, {error: true}); return; }
            var btn = form.querySelector('[type=submit]');
            btn.disabled = true;
            ui.send(base + '/conversation/' + convId + '/move', {file_id: 'new', label: label})
                .then(function () { ui.reload(fmt(L.opened, {file: label})); })
                .catch(function (e) { btn.disabled = false; ui.fail(e); });
        };
    }
    if (!fileId) { return; }

    // Due date: saved as soon as a whole date is picked or typed.
    var due = q('.cf-due-input'), dueClear = q('.cf-due-clear');
    function saveDue(value) {
        var prev = due.getAttribute('data-current');
        if (value === prev) { return; }
        due.disabled = true; if (dueClear) { dueClear.disabled = true; }
        ui.send(base + '/' + fileId + '/due', {due_date: value})
            .then(function (j) {
                var msg = j.due_date ? fmt(L.due_set, {date: j.date_text}) : L.due_cleared;
                ui.reload(msg, {kind: 'due', file: fileId, to: prev});
            })
            .catch(function (e) { due.value = prev; due.disabled = false; if (dueClear) { dueClear.disabled = false; } ui.fail(e); });
    }
    if (due) { due.addEventListener('change', function () { if (due.value || due.validity.valid) { saveDue(due.value); } }); }
    if (dueClear) { dueClear.onclick = function () { saveDue(''); }; }

    // Return type: the server says what it did to the checklist.
    var tp = q('.cf-type-pick');
    if (tp) { tp.onchange = function () {
        var prev = tp.getAttribute('data-current');
        if (!tp.value) { tp.value = prev; return; }
        tp.disabled = true;
        ui.send(base + '/' + fileId + '/return-type', {template_id: tp.value})
            .then(function (j) { ui.reload(j.msg || ''); })
            .catch(function (e) { tp.value = prev; tp.disabled = false; ui.fail(e); });
    }; }

    // Remember whether the checklist and the activity list are open across reloads.
    [['.cf-checklist', 'cf-checklist-open'], ['.cf-activity', 'cf-activity-open']].forEach(function (p) {
        var det = q(p[0]);
        if (!det) { return; }
        try { if (localStorage.getItem(p[1]) === '1') { det.open = true; } } catch (e) {}
        det.addEventListener('toggle', function () { try { localStorage.setItem(p[1], det.open ? '1' : '0'); } catch (e) {} });
    });

    // Checklist status: one click, saved in place.
    function refreshSummary() {
        var rows = qa('.cf-item'), got = 0, out = 0, meter = q('.cf-meter');
        for (var i = 0; i < rows.length; i++) {
            var s = rows[i].getAttribute('data-status');
            if (s === 'received') { got++; }
            if (s === 'outstanding') { out++; }
            if (meter && meter.children[i]) { meter.children[i].className = 'is-' + s; }
        }
        var c = q('.cf-check-count'); if (c) { c.textContent = fmt(L.of_received, {got: got, total: rows.length}); }
        var chip = q('.cf-check-summary');
        if (chip) {
            chip.className = 'cf-chip cf-check-summary ' + (out ? 'cf-chip-amber' : 'cf-chip-green');
            chip.innerHTML = out ? '' : '<span class="glyphicon glyphicon-ok" aria-hidden="true"></span>';
            chip.appendChild(document.createTextNode(out ? out + ' ' + L.outstanding : L.nothing_out));
        }
        var rm = q('.cf-reminder'); if (rm) { rm.disabled = !out; }
        var h = q('.cf-reminder-help'); if (h) { h.textContent = out ? L.help_out : L.help_none; }
    }
    var icons = {outstanding: 'glyphicon-time', received: 'glyphicon-ok', not_needed: 'glyphicon-minus'};
    var rows = qa('.cf-item');
    for (var r = 0; r < rows.length; r++) { (function (row) {
        var cur = row.className.match(/is-(\w+)/);
        row.setAttribute('data-status', cur ? cur[1] : 'outstanding');
        var btns = row.querySelectorAll('.cf-item-status');
        for (var b = 0; b < btns.length; b++) { (function (btn) {
            btn.onclick = function () {
                if (btn.getAttribute('aria-pressed') === 'true') { return; }
                var status = btn.getAttribute('data-status');
                for (var k = 0; k < btns.length; k++) { btns[k].disabled = true; }
                ui.send(base + '/' + fileId + '/items/' + row.getAttribute('data-item') + '/status', {status: status})
                    .then(function () {
                        for (var k = 0; k < btns.length; k++) { btns[k].setAttribute('aria-pressed', btns[k] === btn ? 'true' : 'false'); }
                        row.className = 'cf-item is-' + status;
                        row.setAttribute('data-status', status);
                        row.querySelector('.cf-item-icon .glyphicon').className = 'glyphicon ' + icons[status];
                        row.querySelector('.cf-item-who').textContent = me + ', ' + new Date().toLocaleDateString('en-US', {month: 'short', day: 'numeric'});
                        refreshSummary();
                        ui.toast(fmt(L.status_saved, {item: row.getAttribute('data-name'), status: statusNames[status] || status}));
                    })
                    .catch(ui.fail)
                    .then(function () { for (var k = 0; k < btns.length; k++) { btns[k].disabled = false; } });
            };
        })(btns[b]); }
        var rmBtn = row.querySelector('.cf-item-remove');
        rmBtn.onclick = function () {
            rmBtn.disabled = true;
            ui.send(base + '/' + fileId + '/items/' + row.getAttribute('data-item') + '/remove')
                .then(function () { ui.reload(fmt(L.removed, {item: row.getAttribute('data-name')})); })
                .catch(function (e) { rmBtn.disabled = false; ui.fail(e); });
        };
    })(rows[r]); }

    // Add an item; the field gets the focus back after the reload.
    var addForm = q('.cf-add'), nm = q('.cf-item-name');
    try { if (sessionStorage.getItem('cf-focus-add') === String(fileId)) { sessionStorage.removeItem('cf-focus-add'); q('.cf-checklist').open = true; nm.focus(); } } catch (e) {}
    if (addForm) { addForm.onsubmit = function (e) {
        e.preventDefault();
        var name = nm.value.trim();
        if (!name) { nm.focus(); return; }
        var btn = q('.cf-item-add'); btn.disabled = true;
        ui.send(base + '/' + fileId + '/items', {name: name})
            .then(function () { try { sessionStorage.setItem('cf-focus-add', String(fileId)); } catch (e) {} ui.reload(fmt(L.added, {item: name})); })
            .catch(function (e) { btn.disabled = false; ui.fail(e); });
    }; }

    var wt = q('.cf-waiting');
    if (wt) { wt.onclick = function () {
        var on = wt.getAttribute('data-on');
        wt.disabled = true;
        ui.send(base + '/' + fileId + '/waiting', {on: on})
            .then(function () { ui.reload(on === '1' ? L.waiting_on : L.waiting_off, on === '1' ? {kind: 'waiting', file: fileId} : null); })
            .catch(function (e) { wt.disabled = false; ui.fail(e); });
    }; }

    var rm = q('.cf-reminder');
    if (rm) { rm.onclick = function () {
        rm.disabled = true;
        ui.send(base + '/' + fileId + '/reminder').then(function (j) {
            if (j.status === 'draft') {
                if (j.conversation_id == convId) { ui.reload(L.reminder); } else { ui.later(L.reminder); location.href = j.url; }
                return;
            }
            var box = q('.cf-reminder-text');
            box.hidden = false;
            q('.cf-reminder-reason').textContent = j.reason || '';
            box.querySelector('textarea').value = j.text || '';
            rm.disabled = false;
        }).catch(function (e) { rm.disabled = false; ui.fail(e); });
    }; }
    var cp = q('.cf-reminder-copy');
    if (cp) { cp.onclick = function () {
        var t = q('.cf-reminder-text textarea');
        var done = function () { ui.toast(L.copied); };
        if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(t.value).then(done, function () { t.select(); }); }
        else { t.select(); try { document.execCommand('copy'); done(); } catch (e) {} }
    }; }
})();
</script>
@endif
