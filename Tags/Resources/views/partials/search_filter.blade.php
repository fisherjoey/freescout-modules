{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $tg_strings = [
        'list' => __('Tags'),
        'create' => '',
        'none' => __('No tags to choose from.'),
        'nomatch' => __('No matching tags.'),
    ];
    $tg_styles = \Modules\Tags\Entities\Tag::chipStylesByHex();
@endphp
<div class="col-sm-6 form-group @if (isset($filters['tag'])) active @endif" data-filter="tag">
    <label for="tg-search-input">{{ __('Tag') }} <b class="remove" data-toggle="tooltip" title="{{ __('Remove filter') }}">×</b></label>
    <div class="tg-combo tg-search-combo">
        <input type="text" id="tg-search-input" name="f[tag]" value="{{ $filters['tag'] ?? '' }}" class="form-control" maxlength="{{ \Modules\Tags\Entities\Tag::MAX_NAME_LENGTH }}" autocomplete="off" placeholder="{{ __('Choose a tag') }}" @if (empty($filters['tag'])) disabled @endif>
    </div>
    {{-- The names the user may see, read by the script below. Not linked to the input, so no browser shows its own list. --}}
    <datalist id="tg-search-tags">
        @foreach ($all_tags as $t)
            <option value="{{ $t->name }}" data-color="{{ $t->hex() }}"></option>
        @endforeach
    </datalist>
</div>
<script{!! \Helper::cspNonceAttr() !!}>
@include('tags::partials.combobox_js')
(function () {
    var input = document.getElementById('tg-search-input');
    var data = document.getElementById('tg-search-tags');
    if (!input || !data || input.getAttribute('data-tg-combo')) { return; }
    input.setAttribute('data-tg-combo', '1');
    var all = Array.prototype.map.call(data.querySelectorAll('option'), function (o) {
        return {name: o.value, color: o.getAttribute('data-color')};
    });
    new window.TgCombo(input, {
        styles: @json($tg_styles),
        labels: @json($tg_strings),
        allowCreate: false,
        source: function (q, cb) {
            var lower = q.toLowerCase();
            var starts = [], contains = [];
            all.forEach(function (t) {
                var i = t.name.toLowerCase().indexOf(lower);
                if (i === 0) { starts.push(t); } else if (i > 0) { contains.push(t); }
            });
            cb(starts.concat(contains).slice(0, 50));
        },
        onPick: function (tag) { input.value = tag.name; input.focus(); }
    });
})();
</script>
