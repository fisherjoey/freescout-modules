{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $tg_strings = [
        'add' => __('Add tag'),
        'list' => __('Tag suggestions'),
        'create' => __('Add new tag ":name"'),
        'none' => __('No tags yet. Type a name to create one.'),
        'nomatch' => __('No matching tags.'),
        'remove' => __('Remove tag'),
        'removeNamed' => __('Remove tag :name'),
        'searchTitle' => __('Conversations tagged :name'),
        'added' => __('Added tag :name.'),
        'removed' => __('Removed tag :name.'),
        'limit' => __('Tag limit reached (:max). Remove a tag to add another.'),
        'count' => __(':count of :max tags'),
        'failed' => __('Could not save the change. Check your connection and try again.'),
    ];
    $tg_styles = \Modules\Tags\Entities\Tag::chipStylesByHex();
    $tg_base = url('/tags/conversation/' . $conversation->id);
@endphp
<div class="tg-bar" id="tg-bar" data-conversation-id="{{ $conversation->id }}" role="group" aria-label="{{ __('Tags') }}">
    <span class="tg-chips">
        @foreach ($tags as $tag)
            <span class="fs-tag tg-chip" style="{{ $tag->chipStyle() }}" data-tag-id="{{ $tag->id }}"><a class="fs-tag-name" href="{{ $tag->searchUrl() }}" title="{{ __('Conversations tagged :name', ['name' => $tag->name]) }}">{{ $tag->name }}</a><button type="button" class="tg-remove" data-tag-id="{{ $tag->id }}" title="{{ __('Remove tag') }}" aria-label="{{ __('Remove tag :name', ['name' => $tag->name]) }}"><span aria-hidden="true">&times;</span></button></span>
        @endforeach
    </span>
    @if (count($tags) < $max)
        <form class="tg-add tg-combo" autocomplete="off">
            <span class="glyphicon glyphicon-plus" aria-hidden="true"></span>
            <input type="text" class="tg-input" maxlength="{{ $max_length }}" placeholder="{{ __('Add tag') }}" aria-label="{{ __('Add tag') }}" aria-describedby="tg-status-{{ $conversation->id }}">
        </form>
    @else
        <span class="tg-limit">{{ __('Tag limit reached (:max). Remove a tag to add another.', ['max' => $max]) }}</span>
    @endif
    <span class="tg-status" id="tg-status-{{ $conversation->id }}">@if (count($tags) >= $max - 3 && count($tags) < $max){{ __(':count of :max tags', ['count' => count($tags), 'max' => $max]) }}@endif</span>
    <span class="tg-error" role="alert"></span>
    <span class="sr-only tg-live" aria-live="polite"></span>
</div>
<script{!! \Helper::cspNonceAttr() !!}>
@include('tags::partials.combobox_js')
(function () {
    var bar = document.getElementById('tg-bar');
    if (!bar) { return; }
    var token = @json(csrf_token());
    var base = @json($tg_base);
    var suggestUrl = @json(route('tags.suggest'));
    var max = {{ (int) $max }};
    var maxLength = {{ (int) $max_length }};
    var styles = @json($tg_styles);
    var t = @json($tg_strings);
    var chips = bar.querySelector('.tg-chips');
    var errorBox = bar.querySelector('.tg-error');
    var statusBox = bar.querySelector('.tg-status');
    var live = bar.querySelector('.tg-live');
    var busy = false;
    function fill(s, map) {
        return s.replace(/:(\w+)/g, function (m, k) { return Object.prototype.hasOwnProperty.call(map, k) ? String(map[k]) : m; });
    }
    function post(url, data) {
        var body = new URLSearchParams(Object.assign({_token: token}, data || {}));
        return fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, body: body})
            .then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) {
                    if (!r.ok) { throw new Error(j.message || t.failed); }
                    return j;
                });
            }, function () { throw new Error(t.failed); });
    }
    function currentNames() {
        var out = {}, names = chips.querySelectorAll('.fs-tag-name'), i;
        for (i = 0; i < names.length; i++) { out[names[i].textContent.toLowerCase()] = true; }
        return out;
    }
    function chipFor(tag) {
        var span = document.createElement('span');
        span.className = 'fs-tag tg-chip';
        span.setAttribute('style', styles[tag.color] || '');
        span.setAttribute('data-tag-id', String(tag.id));
        var a = document.createElement('a');
        a.className = 'fs-tag-name';
        a.href = tag.url;
        a.title = fill(t.searchTitle, {name: tag.name});
        a.textContent = tag.name;
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'tg-remove';
        b.setAttribute('data-tag-id', String(tag.id));
        b.title = t.remove;
        b.setAttribute('aria-label', fill(t.removeNamed, {name: tag.name}));
        var x = document.createElement('span');
        x.setAttribute('aria-hidden', 'true');
        x.textContent = '×';
        b.appendChild(x);
        span.appendChild(a);
        span.appendChild(b);
        return span;
    }
    function form() { return bar.querySelector('.tg-add'); }
    function ensureInput(show) {
        var f = form(), limit = bar.querySelector('.tg-limit');
        if (show && !f) {
            f = document.createElement('form');
            f.className = 'tg-add tg-combo';
            f.setAttribute('autocomplete', 'off');
            var icon = document.createElement('span');
            icon.className = 'glyphicon glyphicon-plus';
            icon.setAttribute('aria-hidden', 'true');
            var input = document.createElement('input');
            input.type = 'text';
            input.className = 'tg-input';
            input.maxLength = maxLength;
            input.placeholder = t.add;
            input.setAttribute('aria-label', t.add);
            input.setAttribute('aria-describedby', statusBox.id);
            f.appendChild(icon);
            f.appendChild(input);
            bar.insertBefore(f, statusBox);
            wire(f);
        }
        if (f) { f.hidden = !show; }
        if (!show && !limit) {
            limit = document.createElement('span');
            limit.className = 'tg-limit';
            bar.insertBefore(limit, statusBox);
        }
        if (limit) {
            limit.textContent = fill(t.limit, {max: max});
            limit.hidden = show;
        }
    }
    function render(tags) {
        while (chips.firstChild) { chips.removeChild(chips.firstChild); }
        tags.forEach(function (tag) { chips.appendChild(chipFor(tag)); });
        ensureInput(tags.length < max);
        statusBox.textContent = tags.length >= max - 3 && tags.length < max ? fill(t.count, {count: tags.length, max: max}) : '';
    }
    function setBusy(on) {
        busy = on;
        var input = bar.querySelector('.tg-input');
        if (input) { input.setAttribute('aria-busy', on ? 'true' : 'false'); }
    }
    function add(name) {
        name = String(name || '').replace(/\s+/g, ' ').trim();
        if (name === '' || busy) { return; }
        errorBox.textContent = '';
        setBusy(true);
        post(base + '/add', {name: name}).then(function (j) {
            render(j.tags || []);
            live.textContent = fill(t.added, {name: j.tag ? j.tag.name : name});
            var f = form(), input = bar.querySelector('.tg-input');
            if (input && f && !f.hidden) { input.value = ''; input.focus(); }
            else { var rm = chips.querySelectorAll('.tg-remove'); if (rm.length) { rm[rm.length - 1].focus(); } }
        }).catch(function (e) {
            errorBox.textContent = e.message;
        }).then(function () { setBusy(false); });
    }
    function remove(btn) {
        if (busy) { return; }
        var chip = btn.closest('.tg-chip');
        var name = chip.querySelector('.fs-tag-name').textContent;
        var idx = Array.prototype.indexOf.call(chips.querySelectorAll('.tg-chip'), chip);
        errorBox.textContent = '';
        setBusy(true);
        btn.disabled = true;
        post(base + '/remove', {tag_id: btn.getAttribute('data-tag-id')}).then(function (j) {
            render(j.tags || []);
            live.textContent = fill(t.removed, {name: name});
            var left = chips.querySelectorAll('.tg-remove');
            var next = left[Math.min(idx, left.length - 1)];
            if (next) { next.focus(); } else { var input = bar.querySelector('.tg-input'); if (input) { input.focus(); } }
        }).catch(function (e) {
            btn.disabled = false;
            errorBox.textContent = e.message;
        }).then(function () { setBusy(false); });
    }
    function suggest(q, cb) {
        fetch(suggestUrl + '?q=' + encodeURIComponent(q), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.ok ? r.json() : {tags: []}; })
            .then(function (j) { cb(j.tags || []); })
            .catch(function () { cb([]); });
    }
    function wire(f) {
        var input = f.querySelector('.tg-input');
        new window.TgCombo(input, {
            source: suggest,
            allowCreate: true,
            styles: styles,
            exclude: currentNames,
            labels: t,
            onPick: function (item) { add(item.create !== undefined ? item.create : item.name); },
            onEnter: function (e) { e.preventDefault(); add(input.value); },
            onKey: function (e) {
                // Backspace in an empty box moves to the last tag's remove button.
                if (e.key === 'Backspace' && input.value === '') {
                    var rm = chips.querySelectorAll('.tg-remove');
                    if (rm.length) { e.preventDefault(); rm[rm.length - 1].focus(); }
                }
            }
        });
        f.addEventListener('submit', function (e) { e.preventDefault(); add(input.value); });
        input.addEventListener('input', function () { errorBox.textContent = ''; });
    }
    if (form()) { wire(form()); }
    bar.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.tg-remove') : null;
        if (btn) { e.preventDefault(); remove(btn); }
    });
    bar.addEventListener('keydown', function (e) {
        var btn = e.target.closest ? e.target.closest('.tg-remove') : null;
        if (!btn) { return; }
        if (e.key === 'Backspace' || e.key === 'Delete') { e.preventDefault(); remove(btn); }
        else if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
            var all = Array.prototype.slice.call(bar.querySelectorAll('.tg-remove, .tg-input'));
            var i = all.indexOf(btn) + (e.key === 'ArrowLeft' ? -1 : 1);
            if (all[i]) { e.preventDefault(); all[i].focus(); }
        }
    });
})();
</script>
