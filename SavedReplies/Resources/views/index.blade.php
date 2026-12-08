{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Saved Replies'))

@section('content')
@php $sr_all = $personal->concat($shared); @endphp
<div class="container sr-manage sr-page">
    <div class="sr-head">
        <h2>{{ __('Saved Replies') }}</h2>
        <a href="{{ route('sr_replies.create') }}" class="btn btn-primary sr-new"><span class="glyphicon glyphicon-plus" aria-hidden="true"></span> {{ __('New saved reply') }}</a>
    </div>
    <p class="sr-intro">{{ __('Text you send often, ready to insert. In a reply or note, click the speech-bubble button in the editor toolbar and pick one. Personal replies are visible only to you. Shared replies are visible to everyone with access to their mailbox.') }}</p>

    @if (!count($sr_all))
        <div class="sr-empty">
            <h3>{{ __('No saved replies yet') }}</h3>
            <p>{{ __('Save a reply you type often, such as the list of documents a client needs to bring, and insert it into any conversation with one click.') }}</p>
            <a href="{{ route('sr_replies.create') }}" class="btn btn-primary">{{ __('Create a saved reply') }}</a>
        </div>
    @else
        <div class="sr-toolbar">
            <div class="sr-search-wrap">
                <span class="glyphicon glyphicon-search" aria-hidden="true"></span>
                <input type="search" class="form-control sr-filter" placeholder="{{ __('Search by name or text') }}" aria-label="{{ __('Search saved replies') }}" aria-controls="sr-table">
            </div>
            <div class="btn-group sr-scope" role="group" aria-label="{{ __('Show') }}">
                <button type="button" class="btn btn-default" data-scope="" aria-pressed="true">{{ __('All') }}</button>
                <button type="button" class="btn btn-default" data-scope="personal" aria-pressed="false">{{ __('Personal') }} ({{ count($personal) }})</button>
                <button type="button" class="btn btn-default" data-scope="shared" aria-pressed="false">{{ __('Shared') }} ({{ count($shared) }})</button>
            </div>
            <span class="sr-count" aria-live="polite"></span>
        </div>
        @include('sr_replies::partials.table', ['replies' => $sr_all])
    @endif
</div>

<div class="modal fade sr-modal" id="sr-delete-modal" tabindex="-1" role="dialog" aria-labelledby="sr-delete-title">
    <div class="modal-dialog modal-sm" role="document">
        <form method="POST" action="" class="modal-content">
            {{ csrf_field() }}
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="sr-delete-title">{{ __('Delete saved reply') }}</h4>
            </div>
            <div class="modal-body">
                <p class="sr-delete-text"></p>
                <p class="sr-delete-shared sr-muted" hidden>{{ __('It is shared, so it will be gone for everyone in its mailbox.') }}</p>
                <p>{{ __('This cannot be undone.') }}</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-link" data-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-danger">{{ __('Delete') }}</button>
            </div>
        </form>
    </div>
</div>
@php
    $sr_strings = [
        'delete' => __('Delete ":name"?'),
        'shown' => __(':count of :total shown'),
        'none' => __('No saved replies match your search.'),
    ];
@endphp
@endsection

@section('javascript')
    @parent
    (function () {
        var t = {!! json_encode($sr_strings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
        var $rows = $('#sr-table tbody tr.sr-row');
        var scope = '';
        function apply() {
            var q = $.trim($('.sr-filter').val() || '').toLowerCase();
            var shown = 0;
            $rows.each(function () {
                var ok = (!scope || this.getAttribute('data-scope') === scope)
                    && (!q || this.getAttribute('data-search').indexOf(q) !== -1);
                this.hidden = !ok;
                if (ok) { shown++; }
            });
            $('#sr-table .sr-nomatch').prop('hidden', shown > 0);
            $('.sr-count').text(shown === $rows.length ? '' : t.shown.replace(':count', shown).replace(':total', $rows.length));
        }
        $('.sr-filter').on('input', apply);
        $('.sr-filter').on('keydown', function (e) { if (e.key === 'Escape' && this.value) { this.value = ''; apply(); } });
        $('.sr-scope').on('click', '.btn', function () {
            scope = $(this).attr('data-scope');
            $('.sr-scope .btn').attr('aria-pressed', 'false');
            $(this).attr('aria-pressed', 'true');
            apply();
        });
        var $modal = $('#sr-delete-modal'), opener = null;
        $('#sr-table').on('click', '.sr-delete', function () {
            opener = this;
            var $row = $(this).closest('tr');
            $modal.find('form').attr('action', $row.attr('data-delete-url'));
            $modal.find('.sr-delete-text').text(t.delete.replace(':name', function () { return $row.attr('data-name'); }));
            $modal.find('.sr-delete-shared').prop('hidden', $row.attr('data-scope') !== 'shared');
            $modal.modal('show');
        });
        $modal.on('shown.bs.modal', function () { $modal.find('.btn-link').trigger('focus'); });
        $modal.on('hidden.bs.modal', function () { if (opener) { opener.focus(); } });
    })();
@endsection
