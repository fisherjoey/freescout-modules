{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $items = $items ?? collect();
    $household = $household ?? null;
    $locked = $locked ?? false;
    $n_out = $items->where('status', 'outstanding')->count();
    $n_got = $items->where('status', 'received')->count();
@endphp
<style>
.cf-bar .cf-checklist > summary { display: list-item; list-style: none; }
.cf-bar .cf-checklist > summary::-webkit-details-marker { display: none; }
.cf-bar .cf-checklist > summary::before { content: "\25B8"; display: inline-block; width: 12px; color: #8a96a3; }
.cf-bar .cf-checklist[open] > summary::before { content: "\25BE"; }
</style>
<div class="cf-bar" style="margin:8px 0;padding:6px 12px;border:1px solid #dfe3e8;border-radius:4px;background:#f7f9fb;font-size:13px;line-height:1.9;">
@if ($locked)
    <span class="text-muted cf-locked">This conversation is in a client file you cannot open, because the file also holds conversations you do not have access to.</span>
@elseif ($file)
    <div class="cf-row">
    <strong>File:</strong>
    @if ($files->count() > 1)
        <select class="cf-file-pick" style="max-width:240px">
            @foreach ($files as $f)
                <option value="{{ $f->id }}" @if ($f->id == $file->id) selected @endif>{{ $f->label }}@if ($f->customer_id != $conversation->customer_id) ({{ optional($f->customer)->getFullName(true) ?: 'Customer #'.$f->customer_id }})@endif @if ($f->closed_at) (closed)@endif</option>
            @endforeach
        </select>
    @else
        <span>{{ $file->label }}</span>
    @endif
    &nbsp;<a href="#" class="cf-new" title="Start a new file for this customer and move this conversation into it">+ new file</a>
    @if ($household)&nbsp;<span class="label label-default cf-household" style="font-weight:normal;font-size:11px" title="Household">{{ $household->name }}</span>@endif
    &nbsp;|&nbsp; <strong>Stage:</strong>
    <select class="cf-stage">
        @foreach ($stages as $s)
            <option value="{{ $s->id }}" @if ($s->id == $file->stage_id) selected @endif>{{ $s->name }}</option>
        @endforeach
    </select>
    &nbsp;|&nbsp; <strong>Owner:</strong>
    @if ($file->owner) {{ $file->owner->getFullName() }} @else <em>nobody (pool)</em> @endif
    @if ($file->owner_user_id != auth()->id())
        <button type="button" class="btn btn-default btn-xs cf-take">Take file</button>
    @else
        <button type="button" class="btn btn-default btn-xs cf-release">Release</button>
    @endif
    @php $n = $file->conversationIds()->count(); @endphp
    &nbsp;<span class="text-muted">{{ $n }} {{ $n == 1 ? 'conversation' : 'conversations' }}</span>
    </div>
    <details class="cf-checklist" style="margin:0">
        <summary style="cursor:pointer;outline:none">
            <strong>Checklist:</strong>
            @if ($items->count())
                <span class="cf-check-summary {{ $n_out ? 'text-warning' : 'text-success' }}">{{ $n_out }} outstanding</span><span class="text-muted">, {{ $n_got }} of {{ $items->count() }} received</span>
            @else
                <span class="text-muted">no items</span>
            @endif
            @if ($file->waiting_since)
                &nbsp;@php $dw = $file->daysWaiting(); @endphp<span class="label label-warning cf-waiting-label">Waiting on client {{ $dw == 0 ? 'since today' : $dw . ' ' . ($dw == 1 ? 'day' : 'days') }}</span>
            @endif
        </summary>
        <div style="padding:2px 0 4px 14px;line-height:1.6">
            <table class="cf-items" style="margin-bottom:4px">
            @foreach ($items as $it)
                <tr data-item="{{ $it->id }}">
                    <td style="padding:1px 10px 1px 0">{{ $it->name }}</td>
                    <td style="padding:1px 6px 1px 0">
                        <select class="cf-item-status input-sm" style="height:22px;padding:0 4px;font-size:12px">
                            @foreach (\Modules\ClientFiles\Services\Checklist::$statuses as $value => $label)
                                <option value="{{ $value }}" @if ($it->status === $value) selected @endif>{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td class="text-muted" style="font-size:11px;padding-right:6px">@if ($it->status_at){{ optional(\App\User::find($it->status_user_id))->getFullName() }}, {{ \Carbon\Carbon::parse($it->status_at)->format('M j') }}@endif</td>
                    <td><a href="#" class="cf-item-remove text-muted" title="Remove this item">&times;</a></td>
                </tr>
            @endforeach
            </table>
            <input type="text" class="cf-item-name" maxlength="150" placeholder="Add an item" style="width:180px;height:22px;font-size:12px;padding:0 4px">
            <button type="button" class="btn btn-default btn-xs cf-item-add">Add</button>
            &nbsp;|&nbsp;
            @if ($file->waiting_since)
                <button type="button" class="btn btn-default btn-xs cf-waiting" data-on="0" title="Since {{ $file->waiting_since->format('M j') }}">Stop waiting on client</button>
            @else
                <button type="button" class="btn btn-default btn-xs cf-waiting" data-on="1">Waiting on client</button>
            @endif
            <button type="button" class="btn btn-default btn-xs cf-reminder" @if (!$n_out) disabled title="Nothing is outstanding" @else title="Puts a reminder in a draft reply. Nothing is sent." @endif>Draft reminder</button>
            <div class="cf-reminder-text" style="display:none;margin-top:6px">
                <div class="text-muted cf-reminder-reason" style="font-size:12px"></div>
                <textarea readonly rows="8" style="width:100%;font-size:12px"></textarea>
                <button type="button" class="btn btn-default btn-xs cf-reminder-copy">Copy</button>
            </div>
        </div>
    </details>
    <div class="text-muted cf-history" style="font-size:12px;line-height:1.5">
        @foreach ($file->events()->take(3) as $e){{ \Carbon\Carbon::parse($e->created_at)->format('M j H:i') }}: {{ $e->text }}@if (!$loop->last) &nbsp;&middot;&nbsp; @endif @endforeach
    </div>
@else
    <span class="text-muted">No file yet.</span>
    <a href="#" class="cf-new">Open a file for this customer</a>
@endif
</div>
@if (!$locked)
<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    var token = @json(csrf_token());
    var fileId = {{ $file ? (int) $file->id : 'null' }};
    var convId = {{ (int) $conversation->id }};
    var base = @json(url('/client-files'));
    function send(url, data) {
        var body = new URLSearchParams(Object.assign({_token: token}, data || {}));
        return fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, body: body})
            .then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) {
                    if (!r.ok) { throw new Error(j.msg || j.message || ('HTTP ' + r.status)); }
                    return j;
                });
            });
    }
    function post(url, data) {
        return send(url, data).then(function () { location.reload(); })
            .catch(function (e) { alert('Could not save: ' + e.message); });
    }
    var q = function (s) { return document.querySelector('.cf-bar ' + s); };
    var qa = function (s) { return document.querySelectorAll('.cf-bar ' + s); };
    var st = q('.cf-stage'); if (st) { st.onchange = function () { post(base + '/' + fileId + '/stage', {stage_id: st.value}); }; }
    var tk = q('.cf-take'); if (tk) { tk.onclick = function () { post(base + '/' + fileId + '/take'); }; }
    var rl = q('.cf-release'); if (rl) { rl.onclick = function () { post(base + '/' + fileId + '/release'); }; }
    var fp = q('.cf-file-pick'); if (fp) { fp.onchange = function () { post(base + '/conversation/' + convId + '/move', {file_id: fp.value}); }; }
    var nw = qa('.cf-new');
    for (var i = 0; i < nw.length; i++) { nw[i].onclick = function (e) {
        e.preventDefault();
        var label = prompt('Name for the new file (for example 2026 T1):', @json(date('Y') . ' file'));
        if (label) { post(base + '/conversation/' + convId + '/move', {file_id: 'new', label: label}); }
    }; }

    // Checklist: remember whether it is open across the reloads after each change.
    var det = q('.cf-checklist');
    if (det) {
        try { if (localStorage.getItem('cf-checklist-open') === '1') { det.open = true; } } catch (e) {}
        det.addEventListener('toggle', function () { try { localStorage.setItem('cf-checklist-open', det.open ? '1' : '0'); } catch (e) {} });
    }
    var sels = qa('.cf-item-status');
    for (var j = 0; j < sels.length; j++) { (function (sel) {
        sel.onchange = function () { post(base + '/' + fileId + '/items/' + sel.closest('tr').getAttribute('data-item') + '/status', {status: sel.value}); };
    })(sels[j]); }
    var rms = qa('.cf-item-remove');
    for (var k = 0; k < rms.length; k++) { (function (a) {
        a.onclick = function (e) { e.preventDefault(); post(base + '/' + fileId + '/items/' + a.closest('tr').getAttribute('data-item') + '/remove'); };
    })(rms[k]); }
    var add = q('.cf-item-add'), nm = q('.cf-item-name');
    function addItem() { if (nm.value.trim()) { post(base + '/' + fileId + '/items', {name: nm.value}); } }
    if (add) { add.onclick = addItem; nm.onkeydown = function (e) { if (e.key === 'Enter') { e.preventDefault(); addItem(); } }; }
    var wt = q('.cf-waiting'); if (wt) { wt.onclick = function () { post(base + '/' + fileId + '/waiting', {on: wt.getAttribute('data-on')}); }; }
    var rm = q('.cf-reminder');
    if (rm) { rm.onclick = function () {
        rm.disabled = true;
        send(base + '/' + fileId + '/reminder').then(function (j) {
            if (j.status === 'draft') {
                if (j.conversation_id == convId) { location.reload(); } else { location.href = j.url; }
                return;
            }
            var box = q('.cf-reminder-text');
            box.style.display = '';
            q('.cf-reminder-reason').textContent = j.reason || '';
            box.querySelector('textarea').value = j.text || '';
            rm.disabled = false;
        }).catch(function (e) { rm.disabled = false; alert('Could not make the reminder: ' + e.message); });
    }; }
    var cp = q('.cf-reminder-copy');
    if (cp) { cp.onclick = function () { var t = q('.cf-reminder-text textarea'); t.select(); try { document.execCommand('copy'); } catch (e) {} }; }
})();
</script>
@endif
