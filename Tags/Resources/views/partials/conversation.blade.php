{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<div class="tg-bar" id="tg-bar" data-conversation-id="{{ $conversation->id }}" style="margin:6px 0;padding:6px 12px;font-size:13px;">
    <span class="tg-chips">
        @foreach ($tags as $tag)
            <span class="fs-tag tg-chip" style="background-color: {{ $tag->hex() }};"><a class="fs-tag-name" href="{{ $tag->searchUrl() }}" title="{{ __('Conversations tagged :name', ['name' => $tag->name]) }}">{{ $tag->name }}</a> <a href="#" class="fs-tag-name tg-remove" data-tag-id="{{ $tag->id }}" title="{{ __('Remove tag') }}" aria-label="{{ __('Remove tag :name', ['name' => $tag->name]) }}">&times;</a></span>
        @endforeach
    </span>
    @if (count($tags) < $max)
        <form class="tg-add" style="display:inline-block;margin:0;" autocomplete="off">
            <input type="text" class="tg-input" list="tg-suggest-{{ $conversation->id }}" maxlength="{{ $max_length }}" placeholder="{{ __('Add tag') }}" aria-label="{{ __('Add tag') }}" style="width:140px;padding:1px 6px;border:1px solid #c1cbd4;border-radius:3px;">
            <datalist id="tg-suggest-{{ $conversation->id }}"></datalist>
            <button type="submit" class="btn btn-default btn-xs">{{ __('Add') }}</button>
        </form>
    @else
        <span class="text-muted">{{ __('Tag limit reached (:max).', ['max' => $max]) }}</span>
    @endif
    <span class="tg-error text-danger" style="margin-left:6px;"></span>
</div>
<script{!! \Helper::cspNonceAttr() !!}>
(function () {
    var bar = document.getElementById('tg-bar');
    if (!bar) { return; }
    var token = @json(csrf_token());
    var base = @json(url('/tags/conversation/' . $conversation->id));
    var suggestUrl = @json(route('tags.suggest'));
    var errorBox = bar.querySelector('.tg-error');
    function post(url, data) {
        var body = new URLSearchParams(Object.assign({_token: token}, data || {}));
        return fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, body: body})
            .then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) {
                    if (!r.ok) { throw new Error(j.message || ('HTTP ' + r.status)); }
                    return j;
                });
            })
            .then(function () { location.reload(); })
            .catch(function (e) { errorBox.textContent = e.message; });
    }
    var form = bar.querySelector('.tg-add');
    if (form) {
        var input = form.querySelector('.tg-input');
        var list = form.querySelector('datalist');
        var timer = null;
        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                fetch(suggestUrl + '?q=' + encodeURIComponent(input.value), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                    .then(function (r) { return r.json(); })
                    .then(function (j) {
                        while (list.firstChild) { list.removeChild(list.firstChild); }
                        (j.tags || []).forEach(function (t) {
                            var o = document.createElement('option');
                            o.value = t.name;
                            list.appendChild(o);
                        });
                    }).catch(function () {});
            }, 150);
        });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            errorBox.textContent = '';
            if (input.value.trim() === '') { return; }
            post(base + '/add', {name: input.value});
        });
    }
    var removes = bar.querySelectorAll('.tg-remove');
    for (var i = 0; i < removes.length; i++) {
        removes[i].addEventListener('click', function (e) {
            e.preventDefault();
            post(base + '/remove', {tag_id: this.getAttribute('data-tag-id')});
        });
    }
})();
</script>
