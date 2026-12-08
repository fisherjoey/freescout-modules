{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Retention'))

@section('stylesheets')
    @parent
    @include('audit::partials.styles')
@endsection

@php
    $badges = [
        'done' => ['au-badge-ok', 'glyphicon-ok'],
        'running' => ['au-badge-info', 'glyphicon-refresh'],
        'interrupted' => ['au-badge-warn', 'glyphicon-pause'],
        'partial' => ['au-badge-warn', 'glyphicon-adjust'],
        'failed' => ['au-badge-danger', 'glyphicon-remove'],
    ];
    $conversations = function ($n) {
        return (int) $n === 1 ? __('1 conversation') : __(':n conversations', ['n' => number_format((int) $n)]);
    };
@endphp

@section('content')
<div class="container audit-page au">
    @include('audit::partials.nav', ['tab' => 'retention'])

    <div class="au-explain">
        <section aria-labelledby="au-how">
            <h2 class="au-h" id="au-how">{{ __('How retention works') }}</h2>
            <ul>
                <li>{{ __('Nothing is ever deleted automatically. Conversations are only deleted when an admin goes through the steps at the bottom of this page.') }}</li>
                <li>{{ __('A conversation is eligible when its status is Closed, it was closed more than the chosen number of years ago, and nothing (a message, reply or note) has been added to it since then.') }}</li>
                @if ($client_files)
                    <li>{{ __('A conversation in a client file is eligible only when that file was also closed that long ago.') }}</li>
                @endif
                <li>{{ __('How long to keep client records is the firm\'s decision, so there is no default period.') }}</li>
            </ul>
        </section>
        <section class="au-panel" aria-labelledby="au-period">
            <div class="au-state">
                <h2 class="au-h au-m0" id="au-period">{{ __('Retention period') }}</h2>
                @if ($years)
                    <span class="au-badge au-badge-info">{{ trans_choice('{1} On: 1 year|[2,*] On: :n years', $years, ['n' => $years]) }}</span>
                @else
                    <span class="au-badge au-badge-neutral">{{ __('Off') }}</span>
                @endif
            </div>
            <form method="POST" action="{{ route('audit.retention.settings') }}" class="au-setting au-setting-form">
                {{ csrf_field() }}
                <label for="au-years" class="au-years-label">{{ __('Keep conversations for') }}</label>
                <input type="number" name="retention_years" id="au-years" min="1" max="100" class="form-control input-sm" value="{{ $years }}" aria-describedby="au-years-help">
                <span>{{ __('years after they are closed') }}</span>
                <button type="submit" class="btn btn-default btn-sm" id="au-years-save">{{ __('Save') }}</button>
            </form>
            <p class="au-help" id="au-years-help">{{ __('Leave empty and save to turn the report off.') }}</p>
        </section>
    </div>

    @if (!$years)
        <div class="au-off audit-off">
            <strong>{{ __('The retention report is off') }}</strong>
            {{ __('No retention period is set, so this report lists nothing and nothing can be purged.') }}
            {{ __('It stays off until an admin chooses a period above.') }}
        </div>
    @else
        <div class="au-section">
            <p class="au-sub">
                {{ __('Eligible: conversations with status Closed that were closed before :cutoff (server time) (more than :n years ago).', ['cutoff' => $cutoff->format('Y-m-d H:i'), 'n' => $years]) }}
            </p>
            <div class="au-split">
                <section class="au-card au-card-pad" aria-labelledby="au-elig-title">
                    <div class="au-card-head">
                        <h2 class="au-h" id="au-elig-title">{{ __('Eligible conversations by mailbox') }}</h2>
                    </div>
                    <table class="au-table audit-groups">
                        <thead><tr><th scope="col">{{ __('Mailbox') }}</th><th scope="col" class="au-n">{{ __('Conversations') }}</th></tr></thead>
                        <tbody>
                            @forelse ($groups as $g)
                                <tr><td>{{ $g['mailbox'] !== '' ? $g['mailbox'] : __('(deleted mailbox)') }}</td><td class="au-n">{{ number_format($g['count']) }}</td></tr>
                            @empty
                                <tr><td colspan="2" class="au-muted">{{ __('None. No conversation was closed that long ago.') }}</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot><tr><th scope="row">{{ __('Total') }}</th><th class="au-n audit-total">{{ $total }}</th></tr></tfoot>
                    </table>
                </section>
                <section class="au-card au-card-pad" aria-labelledby="au-total-title">
                    <h2 class="au-h" id="au-total-title">{{ __('Eligible in total') }}</h2>
                    <div class="au-big">{{ $conversations($total) }}</div>
                    <p class="au-help">{{ __('Closed before :date.', ['date' => $cutoff->format('F j, Y')]) }}</p>
                    @if ($total)
                        <p class="au-mt"><a href="{{ route('audit.retention.csv') }}" class="btn btn-default btn-sm au-btn-icon" id="au-ret-csv"><i class="glyphicon glyphicon-download-alt" aria-hidden="true"></i>{{ __('Download the list of eligible conversations (CSV)') }}</a></p>
                        <p class="au-help">{{ __('Subjects can contain client details. The download is recorded in the access log.') }}</p>
                    @endif
                </section>
            </div>
        </div>

        @if ($client_files)
            <section class="au-section" aria-labelledby="au-files-title">
                <h2 class="au-h" id="au-files-title">{{ __('Client files closed more than :n years ago', ['n' => $years]) }} <span class="au-muted">({{ $files_count }})</span></h2>
                <div class="au-card au-mt8">
                    <table class="au-table audit-files">
                        <thead><tr><th scope="col">{{ __('File') }}</th><th scope="col">{{ __('Customer') }}</th><th scope="col">{{ __('Closed (server time)') }}</th><th scope="col" class="au-n">{{ __('Conversations') }}</th></tr></thead>
                        <tbody>
                            @forelse ($files as $f)
                                <tr><td>{{ $f->label }}</td><td>{{ trim($f->first_name . ' ' . $f->last_name) }}</td><td>{{ $f->closed_at }}</td><td class="au-n">{{ $f->conversations }}</td></tr>
                            @empty
                                <tr><td colspan="4" class="au-muted">{{ __('None.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($plan && $plan['count'] > 0)
            <section class="au-danger audit-purge" aria-labelledby="au-danger-title">
                <div class="au-danger-head">
                    <i class="glyphicon glyphicon-warning-sign" aria-hidden="true"></i>
                    <div>
                        <h2 id="au-danger-title">{{ __('Delete eligible conversations for good') }}</h2>
                        <p>{{ __('This cannot be undone. Go through each step before you confirm.') }}</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('audit.retention.purge') }}" id="au-purge-form">
                    {{ csrf_field() }}
                    <input type="hidden" name="expected_count" value="{{ $plan['count'] }}">
                    <input type="hidden" name="fingerprint" value="{{ $plan['fingerprint'] }}">
                    <ol class="au-steps">
                        <li class="au-step">
                            <span class="au-step-n" aria-hidden="true">1</span>
                            <div>
                                <h3>{{ __('Check what will be deleted') }}</h3>
                                <div class="au-dry"><strong>{{ number_format($plan['count']) }}</strong> <span>{{ __('conversations in this run (dry run count)') }}</span></div>
                                <p>{{ __('Dry run: this purge would delete :count conversations for good, oldest closed first, with their threads and attachments. It cannot be undone.', ['count' => $plan['count']]) }}
                                    @if ($total > $plan['count'])
                                        {{ __('At most :cap are deleted per run; run it again for the rest.', ['cap' => $cap]) }}
                                    @endif
                                </p>
                                <p class="au-muted">{{ __('Download the CSV above first if the firm needs a record of what was deleted. If anything changes before you confirm, for example a client writes in, the purge stops and deletes nothing.') }}</p>
                            </div>
                        </li>
                        <li class="au-step">
                            <span class="au-step-n" aria-hidden="true">2</span>
                            <div>
                                <h3>{{ __('Decide about the access log') }}</h3>
                                <label class="au-check"><input type="checkbox" name="remove_access_log" value="1" id="au-remove-log"> <span>{{ __('Also remove access log rows for the purged conversations') }}</span></label>
                                <p class="au-help">{{ __('Off by default: those rows are the record of who viewed what. Other modules\' data is never touched.') }}</p>
                            </div>
                        </li>
                        <li class="au-step">
                            <span class="au-step-n" aria-hidden="true">3</span>
                            <div>
                                <h3>{{ __('Confirm') }}</h3>
                                <label for="au-phrase" class="au-years-label">{{ __('Type') }} <code class="audit-phrase">PURGE {{ $plan['count'] }}</code> {{ __('to confirm') }}</label>
                                <div class="au-confirm">
                                    <input type="text" name="phrase" id="au-phrase" class="form-control" autocomplete="off" spellcheck="false" autocapitalize="off" data-phrase="PURGE {{ $plan['count'] }}" aria-describedby="au-match">
                                    <span class="au-match is-no" id="au-match" aria-live="polite">{{ __('Type the phrase exactly, in capitals.') }}</span>
                                </div>
                                <div class="au-purge-btn">
                                    <button type="submit" class="btn btn-danger" id="au-purge">{{ __('Delete :n conversations for good', ['n' => number_format($plan['count'])]) }}</button>
                                    <span class="au-working" id="au-working" role="status">{{ __('Deleting. Keep this page open until it finishes.') }}</span>
                                </div>
                            </div>
                        </li>
                    </ol>
                </form>
            </section>
        @endif
    @endif

    <section class="au-section" aria-labelledby="au-hist-title">
        <h2 class="au-h" id="au-hist-title">{{ __('Purge history') }}</h2>
        <p class="au-sub">{{ __('Every purge is recorded here and the record cannot be changed from FreeScout.') }}</p>
        <div class="au-card">
            @if (count($purges))
                <table class="au-table audit-purges">
                    <thead><tr><th scope="col">{{ __('When (server time)') }}</th><th scope="col">{{ __('By') }}</th><th scope="col" class="au-n">{{ __('Years') }}</th><th scope="col">{{ __('Closed before') }}</th><th scope="col" class="au-n">{{ __('Deleted') }}</th><th scope="col">{{ __('Outcome') }}</th><th scope="col">{{ __('Notes') }}</th></tr></thead>
                    <tbody>
                        @foreach ($purges as $p)
                            @php $o = $p->displayOutcome(); $b = $badges[$o] ?? ['au-badge-neutral', 'glyphicon-question-sign']; @endphp
                            <tr>
                                <td class="au-nowrap">{{ $p->created_at ? $p->created_at->format('Y-m-d H:i') : '' }}</td>
                                <td>{{ $p->user_name }}</td>
                                <td class="au-n">{{ $p->years }}</td>
                                <td class="au-nowrap">{{ $p->cutoff_at ? $p->cutoff_at->format('Y-m-d H:i') : '' }}</td>
                                <td class="au-n" title="{{ __('Deleted / planned') }}">{{ $p->purged_count }} / {{ $p->requested_count }}</td>
                                <td><span class="au-badge au-badge-cap {{ $b[0] }}"><i class="glyphicon {{ $b[1] }}" aria-hidden="true"></i>{{ __($o) }}</span></td>
                                <td class="au-muted">
                                    {{ \Modules\Audit\Services\Retention::skippedText($p) }}
                                    @if ($p->log_rows_removed !== null) {{ __('Access log rows removed: :n.', ['n' => (int) $p->log_rows_removed]) }} @endif
                                    @if ($p->error) {{ $p->error }} @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="au-empty">
                    <i class="glyphicon glyphicon-time" aria-hidden="true"></i>
                    <strong>{{ __('No purges yet.') }}</strong>
                    {{ __('When an admin deletes conversations, the run is recorded here.') }}
                </div>
            @endif
        </div>
    </section>
</div>
@endsection

@section('javascript')
    @parent
    @if ($years && $plan && $plan['count'] > 0)
    (function () {
        var input = document.getElementById('au-phrase');
        var button = document.getElementById('au-purge');
        var form = document.getElementById('au-purge-form');
        var note = document.getElementById('au-match');
        if (!input || !button || !form) { return; }
        var phrase = input.getAttribute('data-phrase');
        var texts = {
            empty: {!! json_encode(__('Type the phrase exactly, in capitals.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
            no: {!! json_encode(__('Does not match yet.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
            ok: {!! json_encode(__('Matches. The delete button is now on.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
        };
        var update = function () {
            var match = input.value === phrase;
            button.disabled = !match;
            input.classList.toggle('is-match', match);
            note.className = 'au-match ' + (match ? 'is-ok' : 'is-no');
            note.innerHTML = '';
            if (match) {
                var icon = document.createElement('i');
                icon.className = 'glyphicon glyphicon-ok';
                icon.setAttribute('aria-hidden', 'true');
                note.appendChild(icon);
            }
            note.appendChild(document.createTextNode(' ' + (match ? texts.ok : (input.value === '' ? texts.empty : texts.no))));
        };
        input.addEventListener('input', update);
        form.addEventListener('submit', function (e) {
            if (input.value !== phrase) { e.preventDefault(); update(); return; }
            if (form.getAttribute('data-sent')) { e.preventDefault(); return; }
            form.setAttribute('data-sent', '1');
            setTimeout(function () { button.disabled = true; }, 0);
            document.getElementById('au-working').classList.add('is-on');
        });
        update();
    })();
    @endif
@endsection
