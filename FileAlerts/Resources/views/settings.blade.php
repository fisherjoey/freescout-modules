{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('File alerts'))

@section('stylesheets')
    @parent
    @include('filealerts::partials.styles')
@endsection

@php
    $T = \Modules\FileAlerts\Services\Text::class;
    $old = function ($key, $value) {
        $o = old($key);
        return is_string($o) ? $o : $value;
    };
    $runWhen = function ($run) {
        return $run && $run->started_at ? \Modules\FileAlerts\Services\Clock::display($run->started_at) . ' (' . config('app.timezone') . ')' : '';
    };
@endphp

@section('content')
<div class="container fa">
    <h1 class="fa-page-title">{{ __('File alerts') }}</h1>
    <p class="fa-lead">{{ __('Tell people when a file is waiting in a pool for someone to take it, and send each person a short list of their late, due soon and stuck files on weekday mornings.') }}</p>

    @include('partials/flash_messages')

    @if (!$ready)
        <div class="fa-note" id="fa-no-cf">{{ __('Client files is not installed or is missing tables this module needs, so no alerts are sent. Everything here starts working once it is installed.') }}</div>
    @elseif (!$has_due)
        <div class="fa-note" id="fa-no-due">{{ __('This version of Client files has no due dates, so files are never listed as late or due soon. Stuck files are still listed.') }}</div>
    @endif

    <form method="POST" action="{{ route('filealerts.save') }}" id="fa-form">
        {{ csrf_field() }}
        <div class="fa-grid">
            <section class="fa-panel" aria-labelledby="fa-pool-h">
                <div class="fa-head">
                    <h2 class="fa-h" id="fa-pool-h">{{ __('Pool alerts') }}</h2>
                    @if ($pool_enabled)<span class="fa-badge fa-badge-on">{{ __('On') }}</span>@else<span class="fa-badge fa-badge-off">{{ __('Off') }}</span>@endif
                </div>
                <p class="fa-sub">{{ __('When a file moves into a pool stage and nobody owns it, the people who can take it get a note in the bell and an email. Only people on the stage\'s list get it (or everyone, if the stage has no list), only if they can open every conversation in the file, never the person who moved it, and at most once an hour per file.') }}</p>
                <label class="fa-switch">
                    <input type="checkbox" name="pool_enabled" value="1" id="fa-pool" @if ($old('pool_enabled', $pool_enabled ? '1' : '') === '1') checked @endif>
                    <span><strong>{{ __('Send pool alerts') }}</strong>{{ __('Each person can stop the emails on their Notifications page. The bell always shows them.') }}</span>
                </label>
                <div class="fa-fields">
                    <div class="fa-field">
                        <label class="fa-label" for="fa-quiet-start">{{ __('No emails from') }}</label>
                        <input type="time" class="form-control fa-w-time" name="quiet_start" id="fa-quiet-start" value="{{ $old('quiet_start', $quiet_start) }}" required>
                    </div>
                    <div class="fa-field">
                        <label class="fa-label" for="fa-quiet-end">{{ __('until') }}</label>
                        <input type="time" class="form-control fa-w-time" name="quiet_end" id="fa-quiet-end" value="{{ $old('quiet_end', $quiet_end) }}" required>
                    </div>
                    <div class="fa-field">
                        <label class="fa-label" for="fa-quiet-tz">{{ __('Time zone') }}</label>
                        <select class="form-control fa-w-tz" name="quiet_tz" id="fa-quiet-tz">
                            @foreach ($timezones as $tz)
                                <option value="{{ $tz }}" @if ($old('quiet_tz', $quiet_tz) === $tz) selected @endif>{{ $tz }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <p class="fa-help">{{ __('Quiet hours: emails are held until the quiet hours end, then sent if the file is still waiting. The bell is never held. Use the same time twice for no quiet hours.') }}</p>
            </section>

            <section class="fa-panel" aria-labelledby="fa-digest-h">
                <div class="fa-head">
                    <h2 class="fa-h" id="fa-digest-h">{{ __('Daily list and weekly summary') }}</h2>
                    @if ($digest_enabled)<span class="fa-badge fa-badge-on">{{ __('On') }}</span>@else<span class="fa-badge fa-badge-off">{{ __('Off') }}</span>@endif
                </div>
                <p class="fa-sub">{{ ($T::t('At :time on weekdays (:tz), each person gets one email and bell note listing their own files that are late, due within 7 days, or stuck. People with nothing on their list get nothing.', ['time' => $digest_time, 'tz' => $instance_tz])) }}</p>
                <label class="fa-switch">
                    <input type="checkbox" name="digest_enabled" value="1" id="fa-digest" @if ($old('digest_enabled', $digest_enabled ? '1' : '') === '1') checked @endif>
                    <span><strong>{{ __('Send the daily list') }}</strong>{{ __('Each person can stop the email on their Notifications page.') }}</span>
                </label>
                <label class="fa-switch">
                    <input type="checkbox" name="weekly_enabled" value="1" id="fa-weekly" @if ($old('weekly_enabled', $weekly_enabled ? '1' : '') === '1') checked @endif>
                    <span><strong>{{ __('Send admins a weekly summary on Monday') }}</strong>{{ __('Counts per stage and per owner, unassigned files included, and the 15 most urgent files.') }}</span>
                </label>
                <div class="fa-fields">
                    <div class="fa-field">
                        <label class="fa-label" for="fa-days">{{ __('A file is stuck after') }}</label>
                        <div class="fa-inline">
                            <input type="number" min="1" max="365" class="form-control fa-w-days" name="default_days" id="fa-days" value="{{ $old('default_days', (string) $default_days) }}" required>
                            <span>{{ __('days in one stage') }}</span>
                        </div>
                    </div>
                </div>
                <p class="fa-help">{{ __('The same limit applies to waiting on the client. Stages below can have their own limit.') }}</p>
            </section>
        </div>

        <section class="fa-section fa-panel" aria-labelledby="fa-mail-h" id="fa-mail">
            <h2 class="fa-h" id="fa-mail-h">{{ __('Sending') }}</h2>
            @if (count($mailboxes))
                <p class="fa-sub">{{ __('All alert emails go out through one mailbox\'s outgoing email settings, from its address. They only ever go to staff.') }}</p>
                <div class="fa-fields fa-fields-flat">
                    <div class="fa-field">
                        <label class="fa-label" for="fa-mailbox">{{ __('Send alert emails through this mailbox') }}</label>
                        <select class="form-control fa-w-mailbox" name="mailbox_id" id="fa-mailbox">
                            @foreach ($mailboxes as $mb)
                                <option value="{{ $mb->id }}" @if ($sending_mailbox && $sending_mailbox->id == $mb->id) selected @endif>{{ $mb->name }} ({{ $mb->email }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="fa-field">
                        <label class="fa-label" for="fa-cap">{{ __('Most alert emails per day') }}</label>
                        <input type="number" min="1" max="10000" class="form-control fa-w-days" name="daily_cap" id="fa-cap" value="{{ $old('daily_cap', (string) $daily_cap) }}" required>
                    </div>
                </div>
                <p class="fa-help">{{ __('Mail providers limit how much one mailbox may send. Emails past this number wait until the next morning. The bell always shows them at once.') }}</p>
            @else
                <div class="fa-note fa-m0" id="fa-no-mailbox">{{ __('No mailbox has outgoing email set up, so alert emails cannot be sent. Bell alerts still work. Set up outgoing email for a mailbox (Manage > Mailboxes > Connection Settings > Sending Emails) to send them.') }}</div>
            @endif
        </section>

        <section class="fa-section" aria-labelledby="fa-stages-h">
            <h2 class="fa-h" id="fa-stages-h">{{ __('Limit per stage') }}</h2>
            <p class="fa-sub">{{ $T::t('Leave a stage empty to use the limit above (:n days). Enter 0 to never list files in that stage as stuck.', ['n' => $default_days]) }}</p>
            <div class="fa-card fa-stage-card">
                @if (count($stages))
                    <table class="fa-table" id="fa-stage-table">
                        <thead><tr><th scope="col">{{ __('Stage') }}</th><th scope="col">{{ __('Stuck after (days)') }}</th></tr></thead>
                        <tbody>
                            @foreach ($stages as $id => $name)
                                @php
                                    $value = array_key_exists($id, $overrides) ? (string) $overrides[$id] : '';
                                    $o = old('thresholds.' . $id);
                                    if (is_string($o)) { $value = $o; }
                                @endphp
                                <tr>
                                    <td><label for="fa-th-{{ $id }}">{{ $name }}</label></td>
                                    <td><input type="number" min="0" max="365" class="form-control" name="thresholds[{{ $id }}]" id="fa-th-{{ $id }}" value="{{ $value }}" placeholder="{{ $default_days }}"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <div class="fa-card-pad fa-empty">{{ __('There are no stages yet.') }}</div>
                @endif
            </div>
        </section>

        <div class="fa-actions">
            <button type="submit" class="btn btn-primary" id="fa-save">{{ __('Save') }}</button>
        </div>
    </form>

    <div class="fa-split fa-section">
        <section class="fa-card fa-card-pad" aria-labelledby="fa-run-h" id="fa-last-run">
            <h2 class="fa-h" id="fa-run-h">{{ __('Last run of the daily list') }}</h2>
            @if ($last_run)
                @php $d = \Modules\FileAlerts\Services\Digest::describe($last_run->stats); @endphp
                <p class="fa-sub">{{ $runWhen($last_run) }}</p>
                <div class="fa-stats">
                    <div class="fa-stat"><b id="fa-run-sent">{{ (int) $last_run->sent }}</b><span>{{ __('sent') }}</span></div>
                    <div class="fa-stat"><b id="fa-run-skipped">{{ (int) $last_run->skipped }}</b><span>{{ __('skipped') }}</span></div>
                    <div class="fa-stat"><b>{{ (int) ($last_run->stats['weekly'] ?? 0) }}</b><span>{{ __('weekly summaries') }}</span></div>
                </div>
                @if ($d['sent'] || $d['skipped'] || $d['notes'])
                    <ul class="fa-reasons">
                        @foreach (array_merge($d['sent'], $d['skipped'], $d['notes']) as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                @endif
            @else
                <p class="fa-empty">{{ __('It has not run yet. It runs at the time above on weekdays, through FreeScout\'s scheduled tasks.') }}</p>
            @endif
        </section>

        <section class="fa-panel" aria-labelledby="fa-test-h">
            <h2 class="fa-h" id="fa-test-h">{{ __('Try it') }}</h2>
            <p class="fa-sub">{{ $T::t('Sends your own daily list and the weekly summary to :email only, through the same steps as the real run. Nobody else gets anything, and it does not count as today\'s list.', ['email' => auth()->user()->email]) }}</p>
            <form method="POST" action="{{ route('filealerts.test') }}" id="fa-test-form">
                {{ csrf_field() }}
                <button type="submit" class="btn btn-default" id="fa-test" @if (!$ready) disabled @endif><i class="glyphicon glyphicon-envelope" aria-hidden="true"></i> {{ __('Send me a test digest now') }}</button>
            </form>
            @if ($last_test)
                <p class="fa-help" id="fa-last-test">{{ $T::t('Last test: :when.', ['when' => $runWhen($last_test)]) }}</p>
            @endif
        </section>
    </div>
</div>
@endsection
