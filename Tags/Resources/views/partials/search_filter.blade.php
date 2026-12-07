{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<div class="col-sm-6 form-group @if (isset($filters['tag'])) active @endif" data-filter="tag">
    <label>{{ __('Tag') }} <b class="remove" data-toggle="tooltip" title="{{ __('Remove filter') }}">×</b></label>
    <input type="text" name="f[tag]" value="{{ $filters['tag'] ?? '' }}" class="form-control" list="tg-search-tags" maxlength="{{ \Modules\Tags\Entities\Tag::MAX_NAME_LENGTH }}" autocomplete="off" @if (empty($filters['tag'])) disabled @endif>
    <datalist id="tg-search-tags">
        @foreach ($all_tags as $t)
            <option value="{{ $t->name }}"></option>
        @endforeach
    </datalist>
</div>
