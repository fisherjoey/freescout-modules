{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Retention'))

@section('content')
<div class="container audit-page" style="max-width:1150px">
    <h2 style="margin:15px 0">{{ __('Audit') }}</h2>
    @include('audit::partials.nav', ['tab' => 'retention'])

    <form method="POST" action="{{ route('audit.retention.settings') }}" class="form-inline" style="margin-bottom:15px">
        {{ csrf_field() }}
        <label for="au-years">{{ __('Retention period') }}</label>
        <input type="number" name="retention_years" id="au-years" min="1" max="100" class="form-control input-sm" style="width:90px" value="{{ $years }}">
        {{ __('years after a conversation is closed.') }}
        <button type="submit" class="btn btn-default btn-sm" id="au-years-save">{{ __('Save') }}</button>
        <span class="text-help">{{ __('Leave empty to turn the report off. How long to keep client records is the firm\'s decision.') }}</span>
    </form>

    @if (!$years)
        <div class="alert alert-info audit-off">{{ __('No retention period is set, so this report lists nothing and nothing can be purged.') }}</div>
    @else
        <p>
            {{ __('Eligible: conversations with status Closed that were closed before :cutoff (server time) (more than :n years ago).', ['cutoff' => $cutoff->format('Y-m-d H:i'), 'n' => $years]) }}
            @if ($client_files)
                {{ __('A conversation in a client file is eligible only when that file was also closed before then.') }}
            @endif
        </p>

        <h4>{{ __('Eligible conversations by mailbox') }}</h4>
        <table class="table table-condensed audit-groups" style="max-width:500px">
            <thead><tr><th>{{ __('Mailbox') }}</th><th class="text-right">{{ __('Conversations') }}</th></tr></thead>
            <tbody>
                @forelse ($groups as $g)
                    <tr><td>{{ $g['mailbox'] !== '' ? $g['mailbox'] : __('(deleted mailbox)') }}</td><td class="text-right">{{ $g['count'] }}</td></tr>
                @empty
                    <tr><td colspan="2" class="text-help">{{ __('None.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr><th>{{ __('Total') }}</th><th class="text-right audit-total">{{ $total }}</th></tr></tfoot>
        </table>
        @if ($total)
            <p><a href="{{ route('audit.retention.csv') }}" class="btn btn-default btn-sm" id="au-ret-csv">{{ __('Download CSV of eligible conversations') }}</a>
            <span class="text-help">{{ __('Subjects can contain client details. The download is recorded in the access log.') }}</span></p>
        @endif

        @if ($client_files)
            <h4>{{ __('Client files closed more than :n years ago', ['n' => $years]) }} ({{ $files_count }})</h4>
            <table class="table table-condensed audit-files">
                <thead><tr><th>{{ __('File') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Closed (server time)') }}</th><th class="text-right">{{ __('Conversations') }}</th></tr></thead>
                <tbody>
                    @forelse ($files as $f)
                        <tr><td>{{ $f->label }}</td><td>{{ trim($f->first_name . ' ' . $f->last_name) }}</td><td>{{ $f->closed_at }}</td><td class="text-right">{{ $f->conversations }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-help">{{ __('None.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        @endif

        @if ($plan && $plan['count'] > 0)
            <div class="panel panel-danger audit-purge">
                <div class="panel-heading"><strong>{{ __('Purge') }}</strong></div>
                <div class="panel-body">
                    <p>
                        {{ __('Dry run: this purge would delete :count conversations for good, oldest closed first, with their threads and attachments. It cannot be undone.', ['count' => $plan['count']]) }}
                        @if ($total > $plan['count'])
                            {{ __('At most :cap are deleted per run; run it again for the rest.', ['cap' => $cap]) }}
                        @endif
                    </p>
                    <p>{{ __('Download the CSV above first if the firm needs a record of what was deleted.') }}</p>
                    <form method="POST" action="{{ route('audit.retention.purge') }}" class="form-inline" id="au-purge-form">
                        {{ csrf_field() }}
                        <input type="hidden" name="expected_count" value="{{ $plan['count'] }}">
                        <input type="hidden" name="fingerprint" value="{{ $plan['fingerprint'] }}">
                        <label for="au-phrase">{{ __('Type') }} <code class="audit-phrase">PURGE {{ $plan['count'] }}</code> {{ __('to confirm') }}</label>
                        <input type="text" name="phrase" id="au-phrase" class="form-control input-sm" autocomplete="off" data-phrase="PURGE {{ $plan['count'] }}">
                        <button type="submit" class="btn btn-danger btn-sm" id="au-purge" disabled>{{ __('Delete for good') }}</button>
                        <div class="checkbox" style="margin-top:8px">
                            <label><input type="checkbox" name="remove_access_log" value="1" id="au-remove-log"> {{ __('Also remove access log rows for the purged conversations') }}</label>
                            <span class="text-help">{{ __('Off by default: those rows are the record of who viewed what. Other modules\' data is never touched.') }}</span>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endif

    <h4>{{ __('Purge history') }}</h4>
    <table class="table table-condensed audit-purges">
        <thead><tr><th>{{ __('When (server time)') }}</th><th>{{ __('By') }}</th><th>{{ __('Years') }}</th><th>{{ __('Closed before') }}</th><th class="text-right">{{ __('Deleted') }}</th><th>{{ __('Outcome') }}</th><th>{{ __('Notes') }}</th></tr></thead>
        <tbody>
            @forelse ($purges as $p)
                <tr>
                    <td>{{ $p->created_at ? $p->created_at->format('Y-m-d H:i') : '' }}</td>
                    <td>{{ $p->user_name }}</td>
                    <td>{{ $p->years }}</td>
                    <td>{{ $p->cutoff_at ? $p->cutoff_at->format('Y-m-d H:i') : '' }}</td>
                    <td class="text-right">{{ $p->purged_count }} / {{ $p->requested_count }}</td>
                    <td>{{ $p->displayOutcome() }}</td>
                    <td>
                        {{ \Modules\Audit\Services\Retention::skippedText($p) }}
                        @if ($p->log_rows_removed !== null) {{ __('Access log rows removed: :n.', ['n' => (int) $p->log_rows_removed]) }} @endif
                        @if ($p->error) {{ $p->error }} @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-help">{{ __('No purges yet.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection

@section('javascript')
    @parent
    (function () {
        var input = document.getElementById('au-phrase');
        var button = document.getElementById('au-purge');
        if (!input || !button) { return; }
        input.addEventListener('input', function () {
            button.disabled = input.value !== input.getAttribute('data-phrase');
        });
    })();
@endsection
