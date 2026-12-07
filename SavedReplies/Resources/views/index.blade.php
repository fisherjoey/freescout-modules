{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Saved Replies'))

@section('content')
<div class="container sr-manage" style="max-width:900px">
    <h2>
        {{ __('Saved Replies') }}
        <a href="{{ route('sr_replies.create') }}" class="btn btn-primary btn-sm sr-new" style="margin-left:10px">{{ __('New saved reply') }}</a>
    </h2>
    <p class="text-muted">{{ __('Insert these with the speech-bubble button in the reply or note editor. Personal replies are visible only to you. Shared replies are visible to everyone with access to their mailbox. Only admins, and users allowed to edit saved replies, can change them.') }}</p>

    <h3>{{ __('Personal') }}</h3>
    @include('sr_replies::partials.table', ['replies' => $personal, 'show_mailbox' => false, 'empty' => __('You have no personal saved replies.')])

    <h3>{{ __('Shared') }}</h3>
    @include('sr_replies::partials.table', ['replies' => $shared, 'show_mailbox' => true, 'empty' => __('No shared saved replies in your mailboxes.')])
</div>
@endsection

@section('javascript')
    @parent
    $('.sr-delete-form').on('submit', function (e) {
        if (!window.confirm($(this).attr('data-confirm'))) {
            e.preventDefault();
        }
    });
@endsection
