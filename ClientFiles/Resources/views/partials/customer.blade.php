{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@if ($files->count())
<div class="customer-section">
    <strong>Files</strong>
    <ul class="sidebar-block-list" style="margin-top:4px;">
    @foreach ($files as $f)
        <li>{{ $f->label }}: {{ $f->stage ? $f->stage->name : '' }}@if ($f->owner) ({{ $f->owner->getFullName() }})@endif</li>
    @endforeach
    </ul>
</div>
@endif
@if (!$full)
    @if ($household)
    <div class="customer-section cf-household-brief">
        <strong>Household</strong>
        <div style="margin-top:4px"><a href="{{ route('customers.conversations', ['id' => $customer->id]) }}" title="Manage on the customer page">{{ $household->name }}</a>
            <span class="text-muted">({{ $members->map(function ($m) { return $m->getFullName(true); })->implode(', ') }})</span></div>
    </div>
    @endif
@else
<div class="customer-section cf-household" data-customer="{{ $customer->id }}" data-household="{{ $household ? $household->id : '' }}">
    <strong>Household</strong>
    @if ($household)
        <div style="margin-top:4px"><span class="cf-hh-name">{{ $household->name }}</span>
            <a href="#" class="cf-hh-rename small" title="Rename the household">rename</a></div>
        <ul class="sidebar-block-list cf-hh-members" style="margin-top:4px;">
        @foreach ($members as $m)
            <li data-member="{{ $m->id }}">
                @if ($m->id == $customer->id){{ $m->getFullName(true) }} <span class="text-muted">(this customer)</span>@else<a href="{{ route('customers.conversations', ['id' => $m->id]) }}">{{ $m->getFullName(true) }}</a>@endif
                <a href="#" class="cf-hh-remove text-muted" title="Remove from the household">&times;</a>
            </li>
        @endforeach
        </ul>
        <div style="position:relative">
            <input type="text" class="form-control input-sm cf-hh-search" placeholder="Add a member: name or email" autocomplete="off">
            <ul class="dropdown-menu cf-hh-results" style="display:none;position:static;float:none;width:100%;margin-top:2px;box-shadow:none"></ul>
        </div>
        <a href="#" class="cf-hh-delete small text-danger" style="display:inline-block;margin-top:6px">Delete household</a>
    @else
        <div class="text-muted" style="margin:4px 0">Not in a household. Spouses and family who send from different addresses can share one file.</div>
        <div class="input-group input-group-sm">
            <input type="text" class="form-control cf-hh-new-name" maxlength="150" placeholder="Household name" value="{{ $customer->last_name ? $customer->last_name . ' household' : '' }}">
            <span class="input-group-btn"><button type="button" class="btn btn-default cf-hh-create">Create</button></span>
        </div>
    @endif
    <div class="text-danger small cf-hh-error" style="margin-top:4px"></div>
</div>
<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    var box = document.querySelector('.cf-household');
    if (!box) { return; }
    var token = @json(csrf_token());
    var base = @json(url('/client-files/households'));
    var cust = box.getAttribute('data-customer');
    var hh = box.getAttribute('data-household');
    var err = box.querySelector('.cf-hh-error');
    function post(url, data) {
        err.textContent = '';
        var body = new URLSearchParams(Object.assign({_token: token}, data || {}));
        return fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, body: body})
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok) { throw new Error(j.msg || ('HTTP ' + r.status)); }
                location.reload();
            }); })
            .catch(function (e) { err.textContent = e.message; });
    }
    var create = box.querySelector('.cf-hh-create');
    if (create) { create.onclick = function () {
        post(base, {customer_id: cust, name: box.querySelector('.cf-hh-new-name').value});
    }; }
    var rms = box.querySelectorAll('.cf-hh-remove');
    for (var i = 0; i < rms.length; i++) { (function (a) {
        a.onclick = function (e) {
            e.preventDefault();
            var id = a.closest('li').getAttribute('data-member');
            if (confirm('Remove from the household? Their files and conversations stay where they are.')) {
                post(base + '/' + hh + '/members/' + id + '/remove');
            }
        };
    })(rms[i]); }
    var del = box.querySelector('.cf-hh-delete');
    if (del) { del.onclick = function (e) {
        e.preventDefault();
        if (confirm('Delete this household? Files and conversations are not changed.')) { post(base + '/' + hh + '/delete'); }
    }; }
    var ren = box.querySelector('.cf-hh-rename');
    if (ren) { ren.onclick = function (e) {
        e.preventDefault();
        var name = prompt('Household name:', box.querySelector('.cf-hh-name').textContent);
        if (name) { post(base + '/' + hh + '/rename', {name: name}); }
    }; }
    var search = box.querySelector('.cf-hh-search');
    var results = box.querySelector('.cf-hh-results');
    var timer = null;
    if (search) { search.oninput = function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
            var q = search.value.trim();
            if (q.length < 2) { results.style.display = 'none'; return; }
            fetch(base + '/search?q=' + encodeURIComponent(q), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}})
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    results.innerHTML = '';
                    (j.results || []).forEach(function (c) {
                        if (String(c.id) === cust) { return; }
                        var li = document.createElement('li');
                        var a = document.createElement('a');
                        a.href = '#';
                        a.style.whiteSpace = 'normal';
                        a.style.wordBreak = 'break-word';
                        a.style.padding = '3px 8px';
                        a.textContent = c.name + (c.email && c.email !== c.name ? ' <' + c.email + '>' : '') + (c.household ? ' (in ' + c.household + ')' : '');
                        a.onclick = function (e) { e.preventDefault(); results.style.display = 'none'; post(base + '/' + hh + '/members', {customer_id: c.id}); };
                        li.appendChild(a);
                        results.appendChild(li);
                    });
                    if (!results.children.length) {
                        var li = document.createElement('li');
                        li.className = 'disabled';
                        var s = document.createElement('a');
                        s.textContent = 'No customers found';
                        li.appendChild(s);
                        results.appendChild(li);
                    }
                    results.style.display = 'block';
                });
        }, 250);
    }; }
})();
</script>
@endif
