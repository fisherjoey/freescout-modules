{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@if (count($replies))
<table class="table table-striped sr-table">
    <tr>
        <th>{{ __('Name') }}</th>
        @if ($show_mailbox)<th>{{ __('Mailbox') }}</th>@endif
        <th>{{ __('Text') }}</th>
        <th></th>
    </tr>
    @foreach ($replies as $r)
    @php
        $sr_can_edit = $r->canEdit(auth()->user());
        $sr_can_delete = $r->canDelete(auth()->user());
    @endphp
    <tr class="sr-row" data-id="{{ $r->id }}">
        <td class="sr-name">@if ($sr_can_edit)<a href="{{ route('sr_replies.edit', ['id' => $r->id]) }}">{{ $r->name }}</a>@else{{ $r->name }}@endif</td>
        @if ($show_mailbox)<td>{{ $r->mailbox ? $r->mailbox->name : '' }}</td>@endif
        <td class="text-muted sr-preview">{{ \Modules\SavedReplies\Services\SavedReplyService::preview($r->body) }}</td>
        <td style="white-space:nowrap">
            @if ($sr_can_edit)
            <a href="{{ route('sr_replies.edit', ['id' => $r->id]) }}" class="btn btn-default btn-xs">{{ __('Edit') }}</a>
            @endif
            @if ($sr_can_delete)
            <form method="POST" action="{{ route('sr_replies.delete', ['id' => $r->id]) }}" style="display:inline" class="sr-delete-form" data-confirm="{{ __('Delete this saved reply?') }}">
                {{ csrf_field() }}
                <button type="submit" class="btn btn-link btn-xs text-danger">{{ __('Delete') }}</button>
            </form>
            @endif
        </td>
    </tr>
    @endforeach
</table>
@else
<p class="text-muted">{{ $empty }}</p>
@endif
