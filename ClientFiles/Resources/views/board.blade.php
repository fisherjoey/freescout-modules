{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Client files'))

@section('content')
@include('clientfiles::partials.style')
@php
    $cf = \Modules\ClientFiles\Http\Controllers\ClientFilesController::class;
    $open_stages = $stages->filter(function ($s) { return !$s->is_final; });
    $mode_icons = ['pool' => 'glyphicon-inbox', 'named' => 'glyphicon-user', 'round_robin' => 'glyphicon-refresh', 'least_loaded' => 'glyphicon-signal'];
    $DD = \Modules\ClientFiles\Services\DueDates::class;
    $due_icons = ['ok' => 'glyphicon-calendar', 'soon' => 'glyphicon-time', 'late' => 'glyphicon-exclamation-sign'];
@endphp
<div class="cf-board cf-ui">
    <div class="cf-toolbar">
        <h1>{{ __('Client files') }}</h1>
        <div class="btn-group" role="group" aria-label="{{ __('Which files to show') }}">
            <a href="{{ route('clientfiles.board', $sort !== 'stage' ? ['sort' => $sort] : []) }}" class="btn btn-sm {{ $mine ? 'btn-default' : 'btn-primary' }}" @if (!$mine) aria-current="page" @endif>{{ __('All files') }}</a>
            <a href="{{ route('clientfiles.board', ['mine' => 1] + ($sort !== 'stage' ? ['sort' => $sort] : [])) }}" class="btn btn-sm {{ $mine ? 'btn-primary' : 'btn-default' }}" @if ($mine) aria-current="page" @endif>{{ __('My files') }}</a>
        </div>
        <form class="cf-sort" method="GET" action="{{ route('clientfiles.board') }}">
            @if ($mine)<input type="hidden" name="mine" value="1">@endif
            <label for="cf-sort">{{ __('Sort') }}</label>
            <select name="sort" id="cf-sort">
                @foreach ($sorts as $value => $label)
                    <option value="{{ $value }}" @if ($sort === $value) selected @endif>{{ $label }}@if ($value === 'stage') ({{ __('default') }})@endif</option>
                @endforeach
            </select>
            <noscript><button class="btn btn-default btn-sm">{{ __('Apply') }}</button></noscript>
        </form>
        <div class="cf-search">
            <span class="glyphicon glyphicon-search" aria-hidden="true"></span>
            <label class="cf-sr" for="cf-filter">{{ __('Find a client') }}</label>
            <input type="search" id="cf-filter" class="form-control input-sm cf-filter" placeholder="{{ __('Find a client or household') }}" autocomplete="off">
        </div>
        <div class="cf-toolbar-away">
            <button type="button" class="btn btn-default btn-sm cf-away-toggle" aria-expanded="{{ $away['open'] ? 'true' : 'false' }}" aria-controls="cf-away"><span class="glyphicon glyphicon-plane" aria-hidden="true"></span> @if ($away['mine']){{ \Modules\ClientFiles\Services\Away::untilText($away['mine']) }}@else{{ __('Away') }}@endif</button>
        </div>
        @if (auth()->user()->isAdmin())
            <div class="cf-toolbar-admin">
                <a href="{{ route('clientfiles.checklist') }}" class="btn btn-link btn-sm"><span class="glyphicon glyphicon-list-alt" aria-hidden="true"></span> {{ __('Checklists') }}</a>
                <a href="{{ route('clientfiles.stages') }}" class="btn btn-default btn-sm"><span class="glyphicon glyphicon-cog" aria-hidden="true"></span> {{ __('Edit stages') }}</a>
            </div>
        @endif
    </div>
    @php
        $me = auth()->user();
        $AW = \Modules\ClientFiles\Services\Away::class;
        $fmt = function ($d) { return \Carbon\Carbon::parse($d)->format('M j'); };
        $today_s = \Modules\ClientFiles\Services\DueDates::today()->format('Y-m-d');
    @endphp
    <section class="cf-away-panel" id="cf-away" aria-labelledby="cf-away-title" @if (!$away['open']) hidden @endif>
        <h2 id="cf-away-title">{{ __('Away or on vacation') }}</h2>
        @if ($away['mine'])
            @php $m = $away['mine']; @endphp
            <div class="cf-away-status" data-away="{{ $m->id }}">
                <span class="glyphicon glyphicon-plane" aria-hidden="true"></span>
                <span>{{ __('You are away from :from to :to.', ['from' => $fmt($m->starts_on), 'to' => $fmt($m->ends_on)]) }} {{ __(':name looks after your files.', ['name' => $away['names'][$m->delegate_user_id] ?? '?']) }} @if (!$m->started_at){{ __('They are handed over on the first day.') }}@endif</span>
                <button type="button" class="btn btn-default btn-sm cf-away-clear" data-id="{{ $m->id }}">{{ $m->started_at ? __('I am back') : __('Cancel this') }}</button>
            </div>
        @endif
        @if ($away['mine'])<details class="cf-away-change"><summary>{{ __('Change the dates or the person') }}</summary>@endif
        <form class="cf-away-form">
            @if ($me->isAdmin())
                <div class="cf-away-field">
                    <label for="cf-away-user" class="cf-field-label">{{ __('Person') }}</label>
                    <select id="cf-away-user" name="user_id" class="form-control input-sm">
                        @foreach ($away['people'] as $u)<option value="{{ $u->id }}" @if ($u->id == $me->id) selected @endif>{{ $u->getFullName() }}@if ($u->id == $me->id) ({{ __('you') }})@endif</option>@endforeach
                    </select>
                </div>
            @endif
            <div class="cf-away-field">
                <label for="cf-away-from" class="cf-field-label">{{ __('First day away') }}</label>
                <input type="date" id="cf-away-from" name="starts_on" class="form-control input-sm" value="{{ $today_s }}" required>
            </div>
            <div class="cf-away-field">
                <label for="cf-away-to" class="cf-field-label">{{ __('Last day away') }}</label>
                <input type="date" id="cf-away-to" name="ends_on" class="form-control input-sm" min="{{ $today_s }}" required>
            </div>
            <div class="cf-away-field">
                <label for="cf-away-delegate" class="cf-field-label">{{ __('Who looks after the files') }}</label>
                <select id="cf-away-delegate" name="delegate_user_id" class="form-control input-sm" required>
                    <option value="">{{ __('Pick a person') }}</option>
                    @foreach ($away['people'] as $u)<option value="{{ $u->id }}" @if ($u->id == $me->id) disabled @endif>{{ $u->getFullName() }}</option>@endforeach
                </select>
            </div>
            <div class="cf-away-actions">
                <button type="submit" class="btn btn-primary btn-sm">{{ __('Mark away') }}</button>
                <button type="button" class="btn btn-link btn-sm cf-away-close">{{ __('Close') }}</button>
            </div>
            <p class="cf-away-help">{{ __('Open files go to this person on the first day and come back the day after the last day, if they are still with them. New files skip whoever is away.') }}</p>
        </form>
        @if ($away['mine'])</details>@endif
        @if ($me->isAdmin() && count($away['records']))
            <table class="table table-condensed cf-away-list">
                <caption>{{ __('Away now and planned') }}</caption>
                <thead><tr><th scope="col">{{ __('Person') }}</th><th scope="col">{{ __('Dates') }}</th><th scope="col">{{ __('Looks after the files') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col"><span class="cf-sr">{{ __('Actions') }}</span></th></tr></thead>
                <tbody>
                @foreach ($away['records'] as $r)
                    <tr>
                        <td>{{ $away['names'][$r->user_id] ?? ('#' . $r->user_id) }}</td>
                        <td>{{ $fmt($r->starts_on) }} {{ __('to') }} {{ $fmt($r->ends_on) }}</td>
                        <td>{{ $away['names'][$r->delegate_user_id] ?? ('#' . $r->delegate_user_id) }}</td>
                        <td>@if ($r->started_at)<span class="cf-chip cf-chip-amber">{{ __('Away now') }}</span>@else<span class="cf-chip cf-chip-neutral">{{ __('Planned') }}</span>@endif</td>
                        <td><button type="button" class="btn btn-link btn-xs cf-away-clear" data-id="{{ $r->id }}">{{ $r->started_at ? __('End now') : __('Cancel') }}</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <div class="cf-filter-note" aria-live="polite"></div>

    @if ($open_stages->isEmpty())
        <div class="cf-board-empty">
            <p><strong>{{ __('There are no stages yet.') }}</strong></p>
            <p>{{ __('Files move through stages, such as Intake, Prep and Review.') }} @if (auth()->user()->isAdmin())<a href="{{ route('clientfiles.stages') }}">{{ __('Add stages') }}</a>@else{{ __('Ask an administrator to add them.') }}@endif</p>
        </div>
    @else
        @if ($mine && $files->isEmpty())
            <div class="alert alert-info" style="max-width:720px;margin:6px 0 10px">
                {{ __('You do not own any open files right now. Files in a pool stage wait for someone to take them.') }}
                <a href="{{ route('clientfiles.board') }}">{{ __('See all files') }}</a>
            </div>
        @endif
        <div class="cf-columns-wrap">
        <div class="cf-columns" tabindex="0" aria-label="{{ __('Stages') }}">
        @foreach ($open_stages as $stage)
            @php $col = $files->where('stage_id', $stage->id); @endphp
            <section class="cf-col" aria-labelledby="cf-col-{{ $stage->id }}" data-stage="{{ $stage->id }}">
                <div class="cf-col-head">
                    <div class="cf-col-title">
                        <h2 id="cf-col-{{ $stage->id }}">{{ $stage->name }}</h2>
                        <span class="cf-chip cf-chip-neutral cf-col-count" title="{{ __('Files in this stage') }}">{{ $col->count() }}</span>
                    </div>
                    <div class="cf-col-rule cf-mode-label" title="{{ __('How files entering this stage are assigned') }}"><span class="glyphicon {{ $mode_icons[$stage->mode()] ?? 'glyphicon-inbox' }}" aria-hidden="true"></span>{{ $stage->modeLabel() }}</div>
                    @if ($stage->prefer_previous_owner)<div class="cf-col-rule cf-prefer-label" title="{{ __('Files go first to whoever had this client\'s previous file at this stage') }}"><span class="glyphicon glyphicon-repeat" aria-hidden="true"></span>{{ __('Last year\'s preparer first') }}</div>@endif
                </div>
                <ul class="cf-cards">
                @foreach ($col as $f)
                    @php
                        $cid = $newest[$f->id] ?? null;
                        $name = optional($f->customer)->getFullName(true) ?: __('Customer #:id', ['id' => $f->customer_id]);
                        $nc = $counts[$f->id] ?? 0;
                        $d = $f->daysInStage();
                    @endphp
                    <li class="list-group-item cf-card" data-file="{{ $f->id }}">
                        <div class="cf-card-top">
                            @if ($cid)<a class="cf-card-name" href="{{ route('conversations.view', ['id' => $cid]) }}">{{ $name }}</a>@else<span class="cf-card-name" title="{{ __('No conversations left in this file') }}">{{ $name }}</span>@endif
                            @if (isset($households[$f->customer_id]))<span class="cf-chip cf-chip-outline cf-card-household" title="{{ __('Household: :name', ['name' => $households[$f->customer_id]]) }}"><span class="glyphicon glyphicon-home" aria-hidden="true"></span><span class="cf-chip-text">{{ $households[$f->customer_id] }}</span></span>@endif
                        </div>
                        <div class="cf-card-sub">{{ $f->label }} &middot; {{ $nc }} {{ $nc == 1 ? __('conversation') : __('conversations') }}</div>
                        <div class="cf-card-chips">
                            @php $ds = $DD::state($f); @endphp
                            @if ($ds !== 'none')@php $dd = $DD::dateOf($f); @endphp<span class="cf-chip {{ $DD::chipClass($ds) === 'cf-chip-green' ? 'cf-chip-outline' : $DD::chipClass($ds) }} cf-card-due" data-state="{{ $ds }}" title="{{ __('Due :date', ['date' => $dd->format('M j, Y')]) }}"><span class="glyphicon {{ $due_icons[$ds] }}" aria-hidden="true"></span>{{ $ds === 'ok' ? __('Due :date', ['date' => $DD::short($dd)]) : $DD::label($f) }}</span>@endif
                            <span class="cf-chip {{ $d >= 5 ? 'cf-chip-red' : ($d >= 3 ? 'cf-chip-amber' : 'cf-chip-neutral') }} cf-card-days" title="{{ __('Time in this stage') }}"><span class="glyphicon glyphicon-time" aria-hidden="true"></span>{{ $d == 0 ? __('Moved today') : $d . ' ' . ($d == 1 ? __('day in stage') : __('days in stage')) }}</span>
                            @if ($f->waiting_since)@php $dw = $f->daysWaiting(); @endphp<span class="cf-chip {{ $dw >= 5 ? 'cf-chip-red' : 'cf-chip-amber' }} cf-card-waiting" title="{{ __('Waiting on the client since :date', ['date' => $f->waiting_since->format('M j')]) }}"><span class="glyphicon glyphicon-hourglass" aria-hidden="true"></span>{{ __('Waiting') }} {{ $dw == 0 ? __('since today') : $dw . ' ' . ($dw == 1 ? __('day') : __('days')) }}</span>@endif
                            @if (!empty($outstanding[$f->id]))<span class="cf-chip cf-chip-outline cf-card-outstanding" title="{{ __('Checklist items still to come from the client') }}"><span class="glyphicon glyphicon-paperclip" aria-hidden="true"></span>{{ $outstanding[$f->id] }} {{ __('outstanding') }}</span>@endif
                        </div>
                        <div class="cf-card-foot">
                            @if ($f->owner)
                                <span class="cf-owner"><span class="cf-avatar cf-avatar-sm" aria-hidden="true">{{ $cf::initials($f->owner->getFullName()) }}</span><span class="cf-owner-name">{{ $f->owner->getFullName() }}</span></span>
                                @if (isset($away['current'][$f->owner_user_id]))<span class="cf-chip cf-chip-amber cf-away-chip"><span class="glyphicon glyphicon-plane" aria-hidden="true"></span>{{ $AW::untilText($away['current'][$f->owner_user_id]) }}</span>@endif
                            @else
                                <span class="cf-owner cf-owner-none"><span class="cf-avatar cf-avatar-sm cf-avatar-none" aria-hidden="true"><span class="glyphicon glyphicon-user"></span></span><span class="cf-owner-name">{{ __('Unassigned') }}</span></span>
                            @endif
                        </div>
                        @if ($f->away_original_owner_id)<div class="cf-card-cover">{{ __('Covering for :name', ['name' => $away['names'][$f->away_original_owner_id] ?? ('#' . $f->away_original_owner_id)]) }}</div>@endif
                    </li>
                @endforeach
                </ul>
                <div class="cf-col-empty" data-empty="{{ __('No files here') }}" data-nomatch="{{ __('No matches in this stage') }}" @if ($col->count()) hidden @endif>{{ __('No files here') }}</div>
            </section>
        @endforeach
        </div>
        </div>
        <div class="cf-columns-hint" hidden>{{ __('Scroll sideways to see every stage.') }}</div>
    @endif

    <section class="cf-done" aria-labelledby="cf-done-title">
        <h2 id="cf-done-title">{{ __('Recently completed') }}</h2>
        @if ($closed->count())
            <table class="table table-condensed">
                <thead><tr><th scope="col">{{ __('Client') }}</th><th scope="col">{{ __('File') }}</th><th scope="col">{{ __('Completed') }}</th><th scope="col">{{ __('Owner') }}</th></tr></thead>
                <tbody>
                @foreach ($closed as $f)
                    <tr class="cf-done-row">
                        <td>{{ optional($f->customer)->getFullName(true) ?: __('Customer #:id', ['id' => $f->customer_id]) }}</td>
                        <td>{{ $f->label }}</td>
                        <td><time datetime="{{ $f->closed_at->toDateString() }}">{{ $f->closed_at->format('M j, Y') }}</time></td>
                        <td>{{ $f->owner ? $f->owner->getFullName() : __('Unassigned') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @else
            <p class="cf-muted">{{ __('No files completed yet. A file shows here when it reaches the final stage.') }}</p>
        @endif
    </section>
</div>
@include('clientfiles::partials.ui-js')
@php $cf_a = [
    'pick' => __('Pick who looks after the files.'),
    'dates' => __('Enter the first and last day away.'),
]; @endphp
<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    var ui = window.CfUi;
    if (!ui) { return; }
    var f = ui.pending();
    if (f && f.m) { ui.toast(f.m); }
    var T = @json($cf_a);
    var base = @json(url('/client-files/away'));
    var panel = document.getElementById('cf-away'), toggle = document.querySelector('.cf-away-toggle');
    if (!panel || !toggle) { return; }
    function show(on) {
        panel.hidden = !on;
        toggle.setAttribute('aria-expanded', on ? 'true' : 'false');
        if (on) { var first = panel.querySelector('select, input'); if (first) { first.focus(); } } else { toggle.focus(); }
    }
    toggle.onclick = function () { show(panel.hidden); };
    panel.querySelector('.cf-away-close').onclick = function () { show(false); };
    panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') { show(false); } });
    var form = panel.querySelector('.cf-away-form');
    var who = form.querySelector('[name=user_id]'), del = form.querySelector('[name=delegate_user_id]');
    function syncDelegate() {
        var me = who ? who.value : @json((string) auth()->id());
        for (var i = 0; i < del.options.length; i++) {
            var o = del.options[i];
            o.disabled = o.value !== '' && o.value === me;
            if (o.disabled && o.selected) { del.value = ''; }
        }
    }
    if (who) { who.addEventListener('change', syncDelegate); }
    syncDelegate();
    form.onsubmit = function (e) {
        e.preventDefault();
        var data = {starts_on: form.starts_on.value, ends_on: form.ends_on.value, delegate_user_id: del.value};
        if (who) { data.user_id = who.value; }
        if (!data.starts_on || !data.ends_on) { ui.toast(T.dates, {error: true}); return; }
        if (!data.delegate_user_id) { ui.toast(T.pick, {error: true}); del.focus(); return; }
        var btn = form.querySelector('[type=submit]');
        btn.disabled = true;
        ui.send(base, data).then(function (j) { ui.reload(j.msg); }).catch(function (e) { btn.disabled = false; ui.fail(e); });
    };
    var clears = panel.querySelectorAll('.cf-away-clear');
    for (var i = 0; i < clears.length; i++) { (function (b) {
        b.onclick = function () {
            b.disabled = true;
            ui.send(base + '/' + b.getAttribute('data-id') + '/clear').then(function (j) { ui.reload(j.msg); }).catch(function (e) { b.disabled = false; ui.fail(e); });
        };
    })(clears[i]); }
})();
</script>
@php $cf_b = [
    'showing' => __('Showing :n of :total files.'),
    'none' => __('No files match ":q".'),
]; @endphp
<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    // Fade the right edge and say so while more stages sit off screen.
    var cols = document.querySelector('.cf-board .cf-columns'), hint = document.querySelector('.cf-board .cf-columns-hint');
    if (cols) {
        var edge = function () {
            var more = cols.scrollWidth - cols.clientWidth - cols.scrollLeft > 4;
            cols.parentNode.classList.toggle('has-more', more);
            hint.hidden = cols.scrollWidth <= cols.clientWidth + 4;
        };
        cols.addEventListener('scroll', edge, {passive: true});
        window.addEventListener('resize', edge);
        edge();
    }
})();
(function () {
    // Sorting reloads the board with the chosen order.
    var sort = document.getElementById('cf-sort');
    if (sort) { sort.addEventListener('change', function () { sort.form.submit(); }); }
})();
(function () {
    var input = document.getElementById('cf-filter');
    if (!input) { return; }
    var T = @json($cf_b);
    var note = document.querySelector('.cf-filter-note');
    var cards = document.querySelectorAll('.cf-board .cf-card');
    var done = document.querySelectorAll('.cf-board .cf-done-row');
    function text(el) { return (el.textContent || '').toLowerCase(); }
    function hay(card) {
        var n = card.querySelector('.cf-card-name'), h = card.querySelector('.cf-card-household'), s = card.querySelector('.cf-card-sub');
        return text(n) + ' ' + (h ? text(h) : '') + ' ' + (s ? text(s) : '');
    }
    function apply() {
        var q = input.value.trim().toLowerCase(), shown = 0;
        for (var i = 0; i < cards.length; i++) {
            var hit = !q || hay(cards[i]).indexOf(q) !== -1;
            cards[i].hidden = !hit;
            if (hit) { shown++; }
        }
        for (var j = 0; j < done.length; j++) { done[j].hidden = !!q && text(done[j]).indexOf(q) === -1; }
        var cols = document.querySelectorAll('.cf-board .cf-col');
        for (var k = 0; k < cols.length; k++) {
            var all = cols[k].querySelectorAll('.cf-card'), vis = 0;
            for (var m = 0; m < all.length; m++) { if (!all[m].hidden) { vis++; } }
            cols[k].querySelector('.cf-col-count').textContent = q ? vis + ' / ' + all.length : all.length;
            var empty = cols[k].querySelector('.cf-col-empty');
            empty.hidden = vis > 0;
            empty.textContent = all.length ? empty.getAttribute('data-nomatch') : empty.getAttribute('data-empty');
        }
        note.textContent = !q ? '' : (shown ? T.showing.replace(':n', shown).replace(':total', cards.length) : T.none.replace(':q', function () { return input.value.trim(); }));
        try { sessionStorage.setItem('cf-board-filter', input.value); } catch (e) {}
    }
    input.addEventListener('input', apply);
    input.addEventListener('keydown', function (e) { if (e.key === 'Escape') { input.value = ''; apply(); } });
    try { var saved = sessionStorage.getItem('cf-board-filter'); if (saved) { input.value = saved; apply(); } } catch (e) {}
    document.addEventListener('keydown', function (e) {
        if (e.key === '/' && document.activeElement && !/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName)) { e.preventDefault(); input.focus(); }
    });
})();
</script>
@endsection
