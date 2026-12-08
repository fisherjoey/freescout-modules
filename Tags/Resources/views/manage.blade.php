{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Tags'))

@section('content')
@php
    $tg_palette = array_merge(['' => \Modules\Tags\Entities\Tag::DEFAULT_COLOR], $colors);
    $tg_max = \Modules\Tags\Entities\Tag::MAX_NAME_LENGTH;
@endphp
<div class="container tg-manage-page">
    <div class="tg-manage-head">
        <h2>{{ __('Tags') }}</h2>
        @if (count($tags))<span class="text-help">{{ trans_choice(':count tag|:count tags', count($tags), ['count' => count($tags)]) }}</span>@endif
    </div>
    <p class="tg-manage-intro">{{ __('Tags are shared by all mailboxes, so a change here applies to every conversation that has the tag. Click a tag to see its conversations.') }}</p>

    @if (!count($tags))
        <div class="tg-empty">
            <h3>{{ __('No tags yet') }}</h3>
            <p>{{ __('Open any conversation and type a name in the Add tag box under the subject. New tags appear here.') }}</p>
        </div>
    @else
    <table class="tg-table tg-manage">
        <thead>
            <tr>
                <th scope="col">{{ __('Tag') }}</th>
                <th scope="col">{{ __('Conversations') }}</th>
                <th scope="col">{{ __('Colour') }}</th>
                <th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr>
        </thead>
        <tbody>
        @foreach ($tags as $tag)
            <tr data-tag-id="{{ $tag->id }}" data-name="{{ $tag->name }}" data-count="{{ $tag->conversations_count }}" data-merge-url="{{ route('tags.merge', ['id' => $tag->id]) }}" data-delete-url="{{ route('tags.delete', ['id' => $tag->id]) }}" data-chip-style="{{ $tag->chipStyle() }}">
                <td class="tg-name-cell">
                    <span class="tg-name-view"><a href="{{ $tag->searchUrl() }}" class="fs-tag tg-chip" style="{{ $tag->chipStyle() }}" title="{{ __('Conversations tagged :name', ['name' => $tag->name]) }}"><span class="fs-tag-name">{{ $tag->name }}</span></a></span>
                    <form method="POST" action="{{ route('tags.update', ['id' => $tag->id]) }}" class="tg-rename-form" hidden>
                        {{ csrf_field() }}
                        <input type="text" name="name" value="{{ $tag->name }}" maxlength="{{ $tg_max }}" class="form-control input-sm" required aria-label="{{ __('New name for :name', ['name' => $tag->name]) }}">
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                        <button type="button" class="btn btn-link btn-sm tg-rename-cancel">{{ __('Cancel') }}</button>
                    </form>
                </td>
                <td{!! $tag->conversations_count ? '' : ' class="tg-zero"' !!}>{{ $tag->conversations_count }}</td>
                <td>
                    <div class="dropdown">
                        <button type="button" class="tg-color-btn dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="{{ __('Colour of :name: :colour. Change colour', ['name' => $tag->name, 'colour' => \Modules\Tags\Entities\Tag::colorLabel($tag->color)]) }}">
                            <span class="tg-dot" style="background-color: {{ $tag->hex() }};"></span>{{ \Modules\Tags\Entities\Tag::colorLabel($tag->color) }} <span class="caret"></span>
                        </button>
                        <div class="dropdown-menu tg-palette">
                            <form method="POST" action="{{ route('tags.update', ['id' => $tag->id]) }}">
                                {{ csrf_field() }}
                                @foreach ($tg_palette as $key => $hex)
                                    <button type="submit" name="color" value="{{ $key }}" class="tg-swatch" aria-pressed="{{ (string) $tag->color === (string) $key ? 'true' : 'false' }}"><span class="tg-dot" style="background-color: {{ $hex }};"></span>{{ \Modules\Tags\Entities\Tag::colorLabel($key) }}@if ((string) $tag->color === (string) $key)<span class="glyphicon glyphicon-ok" aria-hidden="true"></span>@endif</button>
                                @endforeach
                            </form>
                        </div>
                    </div>
                </td>
                <td class="tg-actions">
                    <button type="button" class="btn btn-default btn-sm tg-rename">{{ __('Rename') }}</button>
                    @if (count($tags) > 1)
                        <button type="button" class="btn btn-default btn-sm tg-merge">{{ __('Merge') }}</button>
                    @endif
                    <button type="button" class="btn btn-link btn-sm tg-danger tg-delete">{{ __('Delete') }}</button>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</div>

@if (count($tags))
{{-- Merge: choose the target, then confirm. --}}
<div class="modal fade tg-modal" id="tg-merge-modal" tabindex="-1" role="dialog" aria-labelledby="tg-merge-title">
    <div class="modal-dialog" role="document">
        <form method="POST" action="" class="modal-content tg-merge-form">
            {{ csrf_field() }}
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="tg-merge-title">{{ __('Merge tag') }}</h4>
            </div>
            <div class="modal-body tg-step-1">
                <p>{{ __('Every conversation with the tag below gets the tag you choose instead. The first tag is then deleted.') }}</p>
                <div class="tg-merge-preview"><span class="tg-from"></span></div>
                <div class="form-group">
                    <label for="tg-merge-into">{{ __('Merge into') }}</label>
                    <select id="tg-merge-into" name="into_id" class="form-control" required>
                        <option value="">{{ __('Choose a tag') }}</option>
                        @foreach ($tags as $other)
                            <option value="{{ $other->id }}" data-count="{{ $other->conversations_count }}" data-chip-style="{{ $other->chipStyle() }}">{{ $other->name }}</option>
                        @endforeach
                    </select>
                    <p class="help-block text-danger tg-merge-error" hidden>{{ __('Choose a tag to merge into.') }}</p>
                </div>
            </div>
            <div class="modal-body tg-step-2" hidden>
                <div class="tg-merge-preview"><span class="tg-from"></span><span class="glyphicon glyphicon-arrow-right" aria-hidden="true"></span><span class="tg-into"></span></div>
                <p class="tg-merge-summary"></p>
                <p>{{ __('This cannot be undone.') }}</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-link tg-step-1" data-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="button" class="btn btn-primary tg-step-1 tg-merge-next">{{ __('Continue') }}</button>
                <button type="button" class="btn btn-link tg-step-2 tg-merge-back" hidden>{{ __('Back') }}</button>
                <button type="submit" class="btn btn-danger tg-step-2" hidden>{{ __('Merge tags') }}</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade tg-modal" id="tg-delete-modal" tabindex="-1" role="dialog" aria-labelledby="tg-delete-title">
    <div class="modal-dialog modal-sm" role="document">
        <form method="POST" action="" class="modal-content">
            {{ csrf_field() }}
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="tg-delete-title">{{ __('Delete tag') }}</h4>
            </div>
            <div class="modal-body">
                <div class="tg-merge-preview"><span class="tg-from"></span></div>
                <p class="tg-delete-summary"></p>
                <p>{{ __('This cannot be undone.') }}</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-link" data-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-danger">{{ __('Delete tag') }}</button>
            </div>
        </form>
    </div>
</div>
@endif
@include('tags::partials.manage_strings')
@endsection

@section('javascript')
    @parent
    tgManageInit();
@endsection
