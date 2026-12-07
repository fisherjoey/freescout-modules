{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', $reply->exists ? __('Edit saved reply') : __('New saved reply'))

@include('partials/editor')

@section('content')
<div class="container" style="max-width:900px">
    <h2>{{ $reply->exists ? __('Edit saved reply') : __('New saved reply') }}</h2>
    <form method="POST" class="sr-form" action="{{ $reply->exists ? route('sr_replies.update', ['id' => $reply->id]) : route('sr_replies.store') }}">
        {{ csrf_field() }}
        <div class="form-group{{ $errors->has('name') ? ' has-error' : '' }}">
            <label for="sr-name">{{ __('Name') }}</label>
            <input type="text" id="sr-name" name="name" class="form-control" maxlength="{{ config('sr_replies.name_max', 150) }}" value="{{ old('name', $reply->name) }}" required autofocus>
            @include('partials/field_error', ['field' => 'name'])
        </div>
        <div class="form-group{{ $errors->has('mailbox_id') ? ' has-error' : '' }}">
            <label for="sr-mailbox">{{ __('Visible to') }}</label>
            @php $current = (string) old('mailbox_id', (string) $reply->mailbox_id); @endphp
            <select id="sr-mailbox" name="mailbox_id" class="form-control">
                <option value="">{{ __('Only me (personal)') }}</option>
                @foreach ($mailboxes as $m)
                    <option value="{{ $m->id }}" @if ($current === (string) $m->id) selected @endif>{{ __('Everyone in mailbox') }}: {{ $m->name }}</option>
                @endforeach
            </select>
            @include('partials/field_error', ['field' => 'mailbox_id'])
        </div>
        <div class="form-group{{ $errors->has('body') ? ' has-error' : '' }}">
            <label for="sr-body">{{ __('Text') }}</label>
            <textarea id="sr-body" name="body" class="form-control" rows="10">{{ old('body', $reply->body) }}</textarea>
            @include('partials/field_error', ['field' => 'body'])
            <p class="help-block">{{ __('Variables such as customer name are filled in when the reply is inserted into a conversation. Use the variables list in the toolbar.') }}</p>
        </div>
        <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
        <a href="{{ route('sr_replies.index') }}" class="btn btn-link">{{ __('Cancel') }}</a>
    </form>
</div>
@endsection

@section('javascript')
    @parent
    summernoteInit('#sr-body', {
        insertVar: true,
        disableDragAndDrop: true,
        toolbar: [
            ['style', ['bold', 'italic', 'underline', 'color', 'lists', 'removeformat', 'link', 'codeview']],
            ['actions-select', ['insertvar']]
        ]
    });
@endsection
