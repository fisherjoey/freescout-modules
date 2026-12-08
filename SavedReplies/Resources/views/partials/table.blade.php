{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<table class="sr-table" id="sr-table">
    <thead>
        <tr>
            <th scope="col">{{ __('Name') }}</th>
            <th scope="col">{{ __('Visible to') }}</th>
            <th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th>
        </tr>
    </thead>
    <tbody>
    @foreach ($replies as $r)
    @php
        $sr_can_edit = $r->canEdit(auth()->user());
        $sr_can_delete = $r->canDelete(auth()->user());
        $sr_preview = \Modules\SavedReplies\Services\SavedReplyService::preview($r->body);
        $sr_scope = $r->isPersonal() ? 'personal' : 'shared';
    @endphp
    <tr class="sr-row" data-id="{{ $r->id }}" data-name="{{ $r->name }}" data-scope="{{ $sr_scope }}" data-search="{{ mb_strtolower($r->name . ' ' . $sr_preview) }}"@if ($sr_can_delete) data-delete-url="{{ route('sr_replies.delete', ['id' => $r->id]) }}"@endif>
        <td>
            <div class="sr-name">@if ($sr_can_edit)<a href="{{ route('sr_replies.edit', ['id' => $r->id]) }}">{{ $r->name }}</a>@else{{ $r->name }}@endif</div>
            <div class="sr-preview">{{ $sr_preview }}</div>
        </td>
        <td class="sr-scope-cell">
            @if ($sr_scope === 'personal')
                <span class="sr-badge sr-badge-personal"><span class="glyphicon glyphicon-user" aria-hidden="true"></span>{{ __('Personal') }}</span>
                <span class="sr-mailbox">{{ __('Only you') }}</span>
            @else
                <span class="sr-badge sr-badge-shared"><span class="glyphicon glyphicon-inbox" aria-hidden="true"></span>{{ __('Shared') }}</span>
                <span class="sr-mailbox">{{ __('Everyone in :mailbox', ['mailbox' => $r->mailbox ? $r->mailbox->name : '']) }}</span>
            @endif
        </td>
        <td class="sr-actions">
            @if ($sr_can_edit)
                <a href="{{ route('sr_replies.edit', ['id' => $r->id]) }}" class="btn btn-default btn-sm" aria-label="{{ __('Edit :name', ['name' => $r->name]) }}">{{ __('Edit') }}</a>
            @endif
            @if ($sr_can_delete)
                <button type="button" class="btn btn-link btn-sm sr-danger sr-delete" aria-label="{{ __('Delete :name', ['name' => $r->name]) }}">{{ __('Delete') }}</button>
            @endif
            @if (!$sr_can_edit && !$sr_can_delete)
                <span class="sr-readonly" tabindex="0" title="{{ __('Only admins, and people an admin allows to edit saved replies, can change shared replies.') }}">{{ __('View only') }}</span>
            @endif
        </td>
    </tr>
    @endforeach
    <tr class="sr-nomatch" hidden><td colspan="3">{{ __('No saved replies match your search.') }}</td></tr>
    </tbody>
</table>
