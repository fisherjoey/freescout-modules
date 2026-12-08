{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@include('clientfiles::partials.style')
@if ($files->count())
<div class="customer-section cf-ui cf-side">
    <strong>{{ __('Files') }}</strong>
    <ul class="cf-side-files">
    @foreach ($files as $f)
        <li>
            <div class="cf-side-file-top">
                <span class="cf-side-file-label">{{ $f->label }}</span>
                @if ($f->closed_at)
                    <span class="cf-chip cf-chip-green" title="{{ __('Completed :date', ['date' => $f->closed_at->format('M j, Y')]) }}"><span class="glyphicon glyphicon-ok" aria-hidden="true"></span>{{ $f->stage ? $f->stage->name : __('Completed') }}</span>
                @elseif ($f->stage)
                    <span class="cf-chip cf-chip-blue"><span class="cf-sr">{{ __('Stage') }}: </span>{{ $f->stage->name }}</span>
                @endif
                @php $ds = \Modules\ClientFiles\Services\DueDates::state($f); @endphp
                @if (!$f->closed_at && $ds !== 'none')
                    @php $dd = \Modules\ClientFiles\Services\DueDates::dateOf($f); @endphp
                    <span class="cf-chip {{ $ds === 'ok' ? 'cf-chip-outline' : \Modules\ClientFiles\Services\DueDates::chipClass($ds) }} cf-side-due" data-state="{{ $ds }}" title="{{ __('Due :date', ['date' => $dd->format('M j, Y')]) }}">{{ $ds === 'ok' ? __('Due :date', ['date' => \Modules\ClientFiles\Services\DueDates::short($dd)]) : \Modules\ClientFiles\Services\DueDates::label($f) }}</span>
                @endif
            </div>
            <div class="cf-side-file-owner">
                @if ($f->owner)<span class="glyphicon glyphicon-user cf-muted" aria-hidden="true" style="font-size:10px"></span> <span class="cf-sr">{{ __('Owner') }}: </span>{{ $f->owner->getFullName() }}@else<span class="cf-muted">{{ __('Unassigned') }}</span>@endif
            </div>
        </li>
    @endforeach
    </ul>
</div>
@endif
@if (!$full)
    @if ($household)
    <div class="customer-section cf-ui cf-household-brief">
        <strong>{{ __('Household') }}</strong>
        <div style="margin-top:6px"><span class="glyphicon glyphicon-home cf-muted" aria-hidden="true" style="font-size:11px"></span> <a href="{{ route('customers.conversations', ['id' => $customer->id]) }}" title="{{ __('Manage the household on the customer page') }}">{{ $household->name }}</a></div>
        <div class="cf-muted cf-small" style="margin-top:2px">{{ $members->map(function ($m) { return $m->getFullName(true); })->implode(', ') }}</div>
    </div>
    @endif
@else
<div class="customer-section cf-ui cf-household" data-customer="{{ $customer->id }}" data-household="{{ $household ? $household->id : '' }}">
    <strong>{{ __('Household') }}</strong>
    @if ($household)
        <div class="cf-hh-head">
            <span class="glyphicon glyphicon-home cf-muted" aria-hidden="true" style="font-size:11px;top:1px"></span>
            <span class="cf-hh-name">{{ $household->name }}</span>
            <button type="button" class="cf-link-btn cf-hh-rename" style="font-size:12px" aria-expanded="false">{{ __('Rename') }}</button>
        </div>
        <form class="cf-inline-form cf-hh-rename-form" hidden>
            <label class="cf-sr" for="cf-hh-rename-input">{{ __('Household name') }}</label>
            <input type="text" class="form-control input-sm" id="cf-hh-rename-input" maxlength="150" value="{{ $household->name }}">
            <button type="submit" class="btn btn-primary btn-sm">{{ __('Save') }}</button>
            <button type="button" class="btn btn-link btn-sm cf-cancel">{{ __('Cancel') }}</button>
        </form>
        <ul class="cf-hh-members" aria-label="{{ __('Members') }}">
        @foreach ($members as $m)
            <li data-member="{{ $m->id }}" data-name="{{ $m->getFullName(true) }}">
                <span class="cf-hh-who">@if ($m->id == $customer->id){{ $m->getFullName(true) }} <span class="cf-muted">({{ __('this customer') }})</span>@else<a href="{{ route('customers.conversations', ['id' => $m->id]) }}">{{ $m->getFullName(true) }}</a>@endif</span>
                <button type="button" class="cf-icon-btn cf-hh-remove" aria-label="{{ __('Remove :name from the household', ['name' => $m->getFullName(true)]) }}" title="{{ __('Remove from the household') }}"><span class="glyphicon glyphicon-remove" aria-hidden="true"></span></button>
            </li>
        @endforeach
        </ul>
        <div class="cf-confirm cf-hh-confirm" hidden role="group">
            <div class="cf-confirm-text"></div>
            <button type="button" class="btn btn-danger btn-xs cf-confirm-yes"></button>
            <button type="button" class="btn btn-link btn-xs cf-cancel">{{ __('Cancel') }}</button>
        </div>
        <div style="position:relative">
            <label for="cf-hh-search" class="cf-muted cf-small" style="margin:2px 0 4px">{{ __('Add a member') }}</label>
            <input type="text" id="cf-hh-search" class="form-control input-sm cf-hh-search" placeholder="{{ __('Name or email') }}" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="cf-hh-results" aria-autocomplete="list">
            <ul class="cf-hh-results" id="cf-hh-results" role="listbox" hidden></ul>
        </div>
        <button type="button" class="cf-link-btn cf-hh-delete" style="color:#9f1230;font-size:12px;margin-top:8px;padding-left:0">{{ __('Delete household') }}</button>
    @else
        <div class="cf-muted" style="margin:6px 0 8px">{{ __('Not in a household. Spouses and family who write from different addresses can share one file.') }}</div>
        <form class="cf-inline-form cf-hh-create-form">
            <label class="cf-sr" for="cf-hh-new-name">{{ __('Household name') }}</label>
            <input type="text" id="cf-hh-new-name" class="form-control input-sm cf-hh-new-name" maxlength="150" placeholder="{{ __('Household name') }}" value="{{ $customer->last_name ? $customer->last_name . ' household' : '' }}">
            <button type="submit" class="btn btn-default btn-sm cf-hh-create">{{ __('Create') }}</button>
        </form>
    @endif
    <div class="cf-hh-error" role="alert"></div>
</div>
@include('clientfiles::partials.ui-js')
@php $cf_h = [
    'remove_q' => __('Remove :name from the household? Their files and conversations stay where they are.'),
    'remove' => __('Remove'),
    'delete_q' => __('Delete this household? Files and conversations are not changed.'),
    'delete' => __('Delete household'),
    'none' => __('No customers found'),
    'in' => __('in :household'),
    'need_name' => __('Type a name for the household.'),
    'created' => __('Household created.'),
    'renamed' => __('Household renamed.'),
    'added' => __(':name added to the household.'),
    'removed' => __(':name removed from the household.'),
    'deleted' => __('Household deleted.'),
]; @endphp
<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    var box = document.querySelector('.cf-household');
    if (!box || !window.CfUi) { return; }
    var ui = window.CfUi;
    var T = @json($cf_h);
    var base = @json(url('/client-files/households'));
    var cust = box.getAttribute('data-customer');
    var hh = box.getAttribute('data-household');
    var err = box.querySelector('.cf-hh-error');
    var f = ui.pending();
    if (f) { ui.toast(f.m); }
    function sub(s, k, v) { return s.replace(':' + k, function () { return v; }); }
    function post(url, data, done) {
        err.textContent = '';
        return ui.send(url, data).then(function () { ui.reload(done); }).catch(function (e) { err.textContent = e.message; });
    }

    var create = box.querySelector('.cf-hh-create-form');
    if (create) { create.onsubmit = function (e) {
        e.preventDefault();
        var name = box.querySelector('.cf-hh-new-name').value.trim();
        if (!name) { err.textContent = T.need_name; return; }
        post(base, {customer_id: cust, name: name}, T.created);
    }; }

    // Rename: inline form instead of a browser prompt.
    var ren = box.querySelector('.cf-hh-rename'), renForm = box.querySelector('.cf-hh-rename-form');
    if (ren) {
        var show = function (on) { renForm.hidden = !on; ren.setAttribute('aria-expanded', on ? 'true' : 'false'); if (on) { renForm.querySelector('input').select(); renForm.querySelector('input').focus(); } else { ren.focus(); } };
        ren.onclick = function () { show(renForm.hidden); };
        renForm.querySelector('.cf-cancel').onclick = function () { show(false); };
        renForm.addEventListener('keydown', function (e) { if (e.key === 'Escape') { show(false); } });
        renForm.onsubmit = function (e) {
            e.preventDefault();
            var name = renForm.querySelector('input').value.trim();
            if (!name) { err.textContent = T.need_name; return; }
            post(base + '/' + hh + '/rename', {name: name}, T.renamed);
        };
    }

    // Remove and delete ask first, inline, instead of a browser confirm.
    var conf = box.querySelector('.cf-hh-confirm');
    var back = null;
    function ask(text, yes, run, after) {
        conf.querySelector('.cf-confirm-text').textContent = text;
        var y = conf.querySelector('.cf-confirm-yes');
        y.textContent = yes;
        y.onclick = run;
        if (after && after.parentNode) { after.parentNode.insertBefore(conf, after.nextSibling); }
        conf.hidden = false;
        y.focus();
    }
    if (conf) {
        conf.querySelector('.cf-cancel').onclick = function () { conf.hidden = true; if (back) { back.focus(); } };
        conf.addEventListener('keydown', function (e) { if (e.key === 'Escape') { conf.hidden = true; if (back) { back.focus(); } } });
    }
    var members = box.querySelector('.cf-hh-members');
    var rms = box.querySelectorAll('.cf-hh-remove');
    for (var i = 0; i < rms.length; i++) { (function (b) {
        b.onclick = function () {
            var li = b.closest('li'), name = li.getAttribute('data-name');
            back = b;
            ask(sub(T.remove_q, 'name', name), T.remove, function () {
                post(base + '/' + hh + '/members/' + li.getAttribute('data-member') + '/remove', {}, sub(T.removed, 'name', name));
            }, members);
        };
    })(rms[i]); }
    var del = box.querySelector('.cf-hh-delete');
    if (del) { del.onclick = function () {
        back = del;
        ask(T.delete_q, T.delete, function () { post(base + '/' + hh + '/delete', {}, T.deleted); }, del);
    }; }

    // Search for a member to add. Arrow keys move through the results.
    var search = box.querySelector('.cf-hh-search');
    var results = box.querySelector('.cf-hh-results');
    var timer = null;
    function close() { results.hidden = true; search.setAttribute('aria-expanded', 'false'); }
    function links() { return results.querySelectorAll('a'); }
    if (search) {
        search.oninput = function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                var q = search.value.trim();
                if (q.length < 2) { close(); return; }
                ui.get(base + '/search?q=' + encodeURIComponent(q)).then(function (j) {
                    results.innerHTML = '';
                    (j.results || []).forEach(function (c) {
                        if (String(c.id) === cust) { return; }
                        var li = document.createElement('li');
                        var a = document.createElement('a');
                        a.href = '#';
                        a.setAttribute('role', 'option');
                        a.textContent = c.name;
                        var s = document.createElement('span');
                        s.className = 'cf-hh-res-sub';
                        s.textContent = [c.email && c.email !== c.name ? c.email : '', c.household ? sub(T.in, 'household', c.household) : ''].filter(Boolean).join(', ');
                        if (s.textContent) { a.appendChild(s); }
                        a.onclick = function (e) { e.preventDefault(); close(); post(base + '/' + hh + '/members', {customer_id: c.id}, sub(T.added, 'name', c.name)); };
                        li.appendChild(a);
                        results.appendChild(li);
                    });
                    if (!results.children.length) {
                        var li = document.createElement('li');
                        var s = document.createElement('span');
                        s.className = 'cf-muted';
                        s.textContent = T.none;
                        li.appendChild(s);
                        results.appendChild(li);
                    }
                    results.hidden = false;
                    search.setAttribute('aria-expanded', 'true');
                }).catch(function (e) { err.textContent = e.message; });
            }, 250);
        };
        search.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' && !results.hidden && links().length) { e.preventDefault(); links()[0].focus(); }
            if (e.key === 'Escape') { close(); }
        });
        results.addEventListener('keydown', function (e) {
            var all = Array.prototype.slice.call(links()), at = all.indexOf(document.activeElement);
            if (e.key === 'ArrowDown' && at < all.length - 1) { e.preventDefault(); all[at + 1].focus(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); if (at > 0) { all[at - 1].focus(); } else { search.focus(); } }
            if (e.key === 'Escape') { close(); search.focus(); }
        });
    }
})();
</script>
@endif
