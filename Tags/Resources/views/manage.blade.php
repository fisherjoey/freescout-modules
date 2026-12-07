{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Tags'))

@section('content')
<div class="container">
    <div class="row">
        <div class="col-xs-12">
            <h3>{{ __('Tags') }}</h3>
            <p class="text-muted">{{ __('Tags are shared by all mailboxes. Renaming or recolouring a tag changes it on every conversation. Merging moves every conversation from one tag to another and deletes the first. Deleting removes the tag from every conversation.') }}</p>

            @if (!count($tags))
                <p>{{ __('No tags yet. Add one from any conversation.') }}</p>
            @else
            <table class="table table-striped tg-manage">
                <thead>
                    <tr>
                        <th>{{ __('Tag') }}</th>
                        <th style="width:90px;">{{ __('Conversations') }}</th>
                        <th>{{ __('Name and colour') }}</th>
                        <th>{{ __('Merge into') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($tags as $tag)
                    <tr data-tag-id="{{ $tag->id }}">
                        <td><a href="{{ $tag->searchUrl() }}" class="fs-tag" style="background-color: {{ $tag->hex() }};"><span class="fs-tag-name">{{ $tag->name }}</span></a></td>
                        <td>{{ $tag->conversations_count }}</td>
                        <td>
                            <form method="POST" action="{{ route('tags.update', ['id' => $tag->id]) }}" class="form-inline">
                                {{ csrf_field() }}
                                <input type="text" name="name" value="{{ $tag->name }}" maxlength="{{ \Modules\Tags\Entities\Tag::MAX_NAME_LENGTH }}" class="form-control input-sm" required aria-label="{{ __('Name') }}">
                                <select name="color" class="form-control input-sm" aria-label="{{ __('Colour') }}">
                                    <option value="" @if (!$tag->color) selected @endif>{{ __('grey') }}</option>
                                    @foreach ($colors as $key => $hex)
                                        <option value="{{ $key }}" @if ($tag->color === $key) selected @endif style="color: {{ $hex }};">{{ __($key) }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-default btn-sm">{{ __('Save') }}</button>
                            </form>
                        </td>
                        <td>
                            @if (count($tags) > 1)
                            <form method="POST" action="{{ route('tags.merge', ['id' => $tag->id]) }}" class="form-inline tg-merge-form">
                                {{ csrf_field() }}
                                <select name="into_id" class="form-control input-sm" required aria-label="{{ __('Merge into') }}">
                                    <option value=""></option>
                                    @foreach ($tags as $other)
                                        @if ($other->id != $tag->id)
                                            <option value="{{ $other->id }}">{{ $other->name }}</option>
                                        @endif
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-default btn-sm">{{ __('Merge') }}</button>
                            </form>
                            @endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('tags.delete', ['id' => $tag->id]) }}" class="tg-delete-form">
                                {{ csrf_field() }}
                                <button type="submit" class="btn btn-link btn-sm" style="color:#d9534f;">{{ __('Delete') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @endif
        </div>
    </div>
</div>
<script{!! \Helper::cspNonceAttr() !!}>
(function () {
    var i, forms = document.querySelectorAll('.tg-delete-form');
    for (i = 0; i < forms.length; i++) {
        forms[i].addEventListener('submit', function (e) {
            if (!confirm(@json(__('Delete this tag and remove it from every conversation?')))) { e.preventDefault(); }
        });
    }
    forms = document.querySelectorAll('.tg-merge-form');
    for (i = 0; i < forms.length; i++) {
        forms[i].addEventListener('submit', function (e) {
            if (!confirm(@json(__('Merge this tag into the selected one? This tag will be deleted.')))) { e.preventDefault(); }
        });
    }
})();
</script>
@endsection
