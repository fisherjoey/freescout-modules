{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $varHelp = [
        'reopen_date' => __('When the office opens again, for example "Tuesday, January 6, 2026 at 10:00 AM". Only the date when there are no office hours.'),
        'closure_label' => __('The label of the closure the closed time runs into. Empty outside closures.'),
        'customer_first_name' => __('The customer\'s first name when it is one short plain word, and "there" otherwise.'),
        'mailbox_name' => __('The name of this mailbox.'),
    ];
    $rows = $form['closures'];
    $rows[] = ['start' => '', 'end' => '', 'label' => ''];
    $todayObj = $today ? \DateTimeImmutable::createFromFormat('!Y-m-d', $today) : null;
    $parse = function ($v) {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $d : null;
    };
    $daysText = function ($n) { return $n === 1 ? __('1 day') : __(':n days', ['n' => $n]); };
    // Upcoming closures for the side timeline: display only, from the values in the form.
    $upcoming = [];
    $past = 0;
    foreach ($form['closures'] as $c) {
        $s = $parse($c['start']);
        $e = $parse($c['end']);
        if (!$s || !$e || $e < $s) {
            continue;
        }
        if ($todayObj && $e < $todayObj) {
            $past++;
            continue;
        }
        $upcoming[] = ['s' => $s, 'e' => $e, 'label' => $c['label'], 'len' => (int) $s->diff($e)->days + 1];
    }
    usort($upcoming, function ($a, $b) { return $a['s'] <=> $b['s']; });
    $unsaved = $preview || $cr_errors;
@endphp
<style {!! \Helper::cspNonceAttr() !!}>
.cr { --cr-ink: #253540; --cr-ink-2: #566675; --cr-hair: #e1e7ec; --cr-line: #cdd6de; --cr-panel: #f5f8fa; color: var(--cr-ink); max-width: 1160px; }
.cr *:focus-visible { outline: 2px solid #0068bd; outline-offset: 2px; }
.cr-layout { display: grid; grid-template-columns: minmax(0, 1fr) 290px; gap: 20px; align-items: start; margin-top: 16px; }
.cr-card { border: 1px solid var(--cr-hair); border-radius: 4px; background: #fff; margin-bottom: 16px; }
.cr-card-head { padding: 14px 18px 0; display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
.cr-card-head h2 { font-size: 15.5px; font-weight: 600; margin: 0 0 3px; }
.cr-card-head p { font-size: 13px; color: var(--cr-ink-2); margin: 0; }
.cr-card-body { padding: 12px 18px 16px; }
.cr-help { font-size: 13px; color: var(--cr-ink-2); margin: 8px 0 0; line-height: 1.5; }
.cr-muted { color: var(--cr-ink-2); }
.cr-m0 { margin: 0; }
.cr-pl0 { padding-left: 0; }
.cr-label { display: block; font-size: 12.5px; font-weight: 600; color: var(--cr-ink-2); margin: 0 0 5px; }

/* Switches (native checkboxes, styled) */
.cr-switch { -webkit-appearance: none; appearance: none; width: 36px; height: 20px; border-radius: 999px; background: #b8c3cd; position: relative; margin: 0; cursor: pointer; flex-shrink: 0; transition: background .15s; vertical-align: middle; }
.cr-switch::after { content: ""; position: absolute; top: 2px; left: 2px; width: 16px; height: 16px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(0, 0, 0, .25); transition: transform .15s; }
.cr-switch:checked { background: #0068bd; }
.cr-switch:checked::after { transform: translateX(16px); }
.cr-switch:focus-visible { outline: 2px solid #0068bd; outline-offset: 2px; }
.cr-toggle { display: inline-flex; align-items: center; gap: 10px; font-weight: 400; margin: 0; cursor: pointer; }
.cr-toggle-strong { font-weight: 600; font-size: 14px; }
.cr-state { font-size: 12.5px; font-weight: 600; border-radius: 999px; padding: 1px 9px; border: 1px solid; white-space: nowrap; }
.cr-state-on { color: #1d5e2b; background: #e7f5ea; border-color: #b9dfc2; }
.cr-state-off { color: #34495a; background: #eef2f5; border-color: #dbe3e9; }

/* Closures */
.cr-closures { width: 100%; border-collapse: collapse; }
.cr-closures th { font-size: 12.5px; font-weight: 600; color: var(--cr-ink-2); padding: 0 6px 6px 0; text-align: left; }
.cr-closures td { padding: 4px 6px 4px 0; vertical-align: middle; }
.cr-closures input[type=date] { width: 150px; }
.cr-closures .cr-len { width: 150px; font-size: 12.5px; white-space: nowrap; }
.cr-closures .cr-x { width: 36px; text-align: right; padding-right: 0; }
.cr-icon-btn { width: 32px; height: 32px; padding: 0; border-radius: 4px; color: #6b7a88; background: transparent; border: 1px solid transparent; }
.cr-icon-btn:hover { color: #9b1f1b; background: #fdecea; border-color: #f1b7b2; }
.cr-chip { display: inline-flex; align-items: center; gap: 5px; border-radius: 999px; padding: 1px 9px; font-size: 12.5px; font-weight: 600; border: 1px solid; white-space: nowrap; line-height: 1.6; }
.cr-chip .glyphicon { font-size: 10.5px; top: 0; }
.cr-chip-neutral { color: #34495a; background: #eef2f5; border-color: #dbe3e9; }
.cr-chip-bad { color: #9b1f1b; background: #fdecea; border-color: #f1b7b2; }
.cr-chip-now { color: #7a1712; background: #fdecea; border-color: #f1b7b2; }
.cr-chip-soon { color: #6f4700; background: #fff4d9; border-color: #efd38c; }
.cr-add { margin-top: 8px; }

/* Office hours */
.cr-hours { width: 100%; max-width: 620px; border-collapse: collapse; margin-top: 12px; }
.cr-hours th, .cr-hours td { padding: 5px 8px 5px 0; vertical-align: middle; border-top: 1px solid #edf1f4; }
.cr-hours tr:first-child th, .cr-hours tr:first-child td { border-top: 0; }
.cr-hours th { font-weight: 600; width: 115px; font-size: 13.5px; }
.cr-hours .cr-daystate { width: 120px; }
.cr-hours input[type=time] { width: 118px; }
.cr-hours .cr-to { width: 28px; color: var(--cr-ink-2); text-align: center; }
.cr-hours .cr-span { color: var(--cr-ink-2); font-size: 12.5px; white-space: nowrap; }
.cr-hours tr.is-closed input[type=time] { background: #f3f5f7; color: #8b98a4; }
.cr-hours tr.is-closed .cr-to { opacity: .5; }
.cr-hours-grid.is-off { opacity: .55; }
.cr-hours-tools { margin-top: 8px; }

/* Message */
.cr-field { margin-bottom: 14px; }
.cr-count { float: right; font-size: 12px; color: var(--cr-ink-2); font-weight: 400; font-variant-numeric: tabular-nums; }
.cr-count.is-over { color: #9b1f1b; font-weight: 600; }
.cr-body { font-family: Menlo, Consolas, "Liberation Mono", monospace; font-size: 13px; line-height: 1.5; }
.cr-vars { width: 100%; border-collapse: collapse; margin-top: 4px; }
.cr-vars td { padding: 6px 8px 6px 0; vertical-align: top; border-top: 1px solid #edf1f4; font-size: 13px; }
.cr-vars tr:first-child td { border-top: 0; }
.cr-vars td:first-child { width: 1%; padding-right: 16px; }
.cr-result:focus { outline: none; }
.cr-var { white-space: nowrap; font-family: Menlo, Consolas, "Liberation Mono", monospace; font-size: 12.5px; background: #eef4fb; color: #0b4f8a; border: 1px solid #c4dbf2; border-radius: 4px; padding: 2px 7px; cursor: pointer; }
.cr-var:hover { background: #dcebfa; }
.cr-var .glyphicon { font-size: 9px; margin-right: 3px; top: 0; }

/* Preview */
.cr-preview-controls { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
.cr-preview-controls input { width: 220px; }
.cr-result { margin-top: 14px; }
.cr-status { display: flex; gap: 10px; align-items: baseline; padding: 10px 14px; border-radius: 4px; border-left: 3px solid; font-size: 13.5px; margin-bottom: 12px; }
.cr-status-closed { background: #fff7f6; border-color: #b42318; }
.cr-status-open { background: #eef8f0; border-color: #2f7d3e; }
.cr-status-none { background: #f5f8fa; border-color: #8b9aa7; }
.cr-mail { border: 1px solid var(--cr-line); border-radius: 4px; overflow: hidden; box-shadow: 0 2px 8px rgba(37, 53, 64, .06); }
.cr-mail-meta { background: #f7f9fb; border-bottom: 1px solid var(--cr-hair); padding: 10px 14px; font-size: 13px; }
.cr-mail-meta div { margin: 1px 0; }
.cr-mail-meta span { display: inline-block; width: 62px; color: var(--cr-ink-2); }
.cr-mail-body { padding: 14px 16px; font-size: 14px; line-height: 1.55; background: #fff; overflow-wrap: anywhere; }
.cr-mail-body p { margin: 0 0 10px; }

/* Side timeline */
.cr-side { position: sticky; top: 12px; }
.cr-side .cr-card-body { padding-top: 10px; }
.cr-upcoming { list-style: none; margin: 0; padding: 0; }
.cr-upcoming li { padding: 9px 0; border-top: 1px solid #edf1f4; }
.cr-upcoming li:first-child { border-top: 0; padding-top: 2px; }
.cr-up-label { font-weight: 600; font-size: 13.5px; display: block; overflow-wrap: anywhere; }
.cr-up-dates { font-size: 13px; color: var(--cr-ink-2); display: block; margin: 1px 0 4px; }
.cr-timeline { list-style: none; margin: 0; padding: 0 0 0 4px; }
.cr-timeline li { position: relative; padding: 0 0 10px 20px; font-size: 13px; }
.cr-timeline li::before { content: ""; position: absolute; left: 4px; top: 14px; bottom: -2px; width: 1px; background: var(--cr-line); }
.cr-timeline li:last-child::before { display: none; }
.cr-dot { position: absolute; left: 0; top: 5px; width: 9px; height: 9px; border-radius: 50%; border: 2px solid; background: #fff; }
.cr-trans-open .cr-dot { border-color: #2f7d3e; background: #2f7d3e; }
.cr-trans-closed .cr-dot { border-color: #b42318; }
.cr-tl-kind { font-weight: 600; }
.cr-trans-open .cr-tl-kind { color: #1d5e2b; }
.cr-trans-closed .cr-tl-kind { color: #9b1f1b; }
.cr-tl-when { color: var(--cr-ink-2); display: block; }

/* Save bar */
.cr-savebar { position: sticky; bottom: 0; z-index: 3; display: flex; align-items: center; gap: 14px; background: rgba(255, 255, 255, .97); border-top: 1px solid var(--cr-line); padding: 12px 0; margin-top: 4px; }
.cr-savebar .btn-primary { font-weight: 600; padding: 7px 22px; }
.cr-dirty { font-size: 13px; color: #6f4700; display: none; align-items: center; gap: 6px; }
.cr-dirty.is-on { display: inline-flex; }

.cr-alert { display: flex; gap: 10px; align-items: baseline; padding: 10px 14px; border-radius: 4px; border-left: 3px solid #b42318; background: #fff7f6; margin: 14px 0 0; font-size: 13.5px; }
.cr-alert .glyphicon { color: #b42318; top: 2px; }

@media (max-width: 1199px) {
    .cr-layout { grid-template-columns: minmax(0, 1fr); }
    .cr-side { position: static; }
}
@media (max-width: 1100px) {
    .cr-closures input[type=date] { width: 140px; }
    .cr-closures .cr-len { width: 140px; }
}
</style>

<div class="cr">
@if (!$timezone_valid)
    <div class="cr-alert" id="cr-tz-error" role="alert">
        <i class="glyphicon glyphicon-exclamation-sign" aria-hidden="true"></i>
        <span>{{ __('The time zone ":tz" in Manage > Settings is not a valid time zone. No closed notices are sent until it is fixed.', ['tz' => $timezone]) }}</span>
    </div>
@endif

@if ($cr_errors)
    <div class="cr-alert" id="cr-errors" role="alert">
        <i class="glyphicon glyphicon-exclamation-sign" aria-hidden="true"></i>
        <div>
            <strong>{{ __('Nothing was saved. Please fix these:') }}</strong>
            @foreach ($cr_errors as $message)
                <div>{{ $message }}</div>
            @endforeach
        </div>
    </div>
@endif

<div class="cr-layout">
<form method="POST" action="{{ route('closurereply.save', ['id' => $mailbox->id]) }}" id="cr-form" data-unsaved="{{ $unsaved ? '1' : '' }}" novalidate>
    {{ csrf_field() }}

    <section class="cr-card" aria-labelledby="cr-h-notice">
        <div class="cr-card-head">
            <div>
                <h2 id="cr-h-notice">{{ __('Closed notice') }}</h2>
                <p>{{ __('Dates and times use the time zone in Manage > Settings') }}: <strong>{{ $timezone }}</strong>.</p>
            </div>
            <span class="cr-state {{ $form['enabled'] === '1' ? 'cr-state-on' : 'cr-state-off' }}" id="cr-enabled-state">{{ $form['enabled'] === '1' ? __('On') : __('Off') }}</span>
        </div>
        <div class="cr-card-body">
            <label class="cr-toggle cr-toggle-strong" for="cr-enabled">
                <input id="cr-enabled" class="cr-switch" type="checkbox" name="enabled" value="1" @if ($form['enabled'] === '1') checked @endif>
                <span>{{ __('Send a closed notice to customers who start a new conversation while the office is closed') }}</span>
            </label>
            <p class="cr-help">
                {{ __('Each customer address gets at most one notice per closed period.') }}
                @if ($core_auto_reply)
                    <br>{{ __('This mailbox also has core\'s Auto Reply turned on. While the office is closed the closed notice replaces it, so only one auto-reply goes out. While open, core\'s Auto Reply works as usual.') }}
                @endif
            </p>
        </div>
    </section>

    <section class="cr-card" aria-labelledby="cr-h-closures">
        <div class="cr-card-head">
            <div>
                <h2 id="cr-h-closures">{{ __('Closures') }}</h2>
                <p>{{ __('Whole days when the office is closed, such as holidays. Overlapping closures are combined. A blank row is ignored.') }}</p>
            </div>
        </div>
        <div class="cr-card-body">
            <table class="cr-closures" id="cr-closures">
                <thead><tr>
                    <th scope="col">{{ __('First day') }}</th>
                    <th scope="col">{{ __('Last day (inclusive)') }}</th>
                    <th scope="col">{{ __('Label (optional)') }}</th>
                    <th scope="col" class="cr-len"><span class="sr-only">{{ __('Length') }}</span></th>
                    <th scope="col" class="cr-x"><span class="sr-only">{{ __('Remove') }}</span></th>
                </tr></thead>
                <tbody>
                @foreach ($rows as $i => $c)
                    <tr class="cr-closure-row">
                        <td><input type="date" class="form-control input-sm cr-start" name="closures[{{ $i }}][start]" value="{{ $c['start'] }}" aria-label="{{ __('Closure :n, first day', ['n' => $i + 1]) }}"></td>
                        <td><input type="date" class="form-control input-sm cr-end" name="closures[{{ $i }}][end]" value="{{ $c['end'] }}" aria-label="{{ __('Closure :n, last day', ['n' => $i + 1]) }}"></td>
                        <td><input type="text" class="form-control input-sm" name="closures[{{ $i }}][label]" value="{{ $c['label'] }}" maxlength="{{ $max_label }}" placeholder="{{ __('For example: Winter break') }}" aria-label="{{ __('Closure :n, label', ['n' => $i + 1]) }}"></td>
                        <td class="cr-len" aria-live="polite"></td>
                        <td class="cr-x"><button type="button" class="btn cr-icon-btn cr-remove" aria-label="{{ __('Remove closure :n', ['n' => $i + 1]) }}" title="{{ __('Remove') }}"><i class="glyphicon glyphicon-trash" aria-hidden="true"></i></button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <button type="button" class="btn btn-default btn-sm cr-add" id="cr-add-closure"><i class="glyphicon glyphicon-plus" aria-hidden="true"></i> {{ __('Add closure') }}</button>
            <span class="sr-only" id="cr-closure-live" aria-live="polite"></span>
        </div>
    </section>

    <section class="cr-card" aria-labelledby="cr-h-hours">
        <div class="cr-card-head">
            <div>
                <h2 id="cr-h-hours">{{ __('Office hours') }}</h2>
                <p>{{ __('Optional. Days marked Closed, and time outside the hours, count as closed. Hours cannot cross midnight.') }}</p>
            </div>
        </div>
        <div class="cr-card-body">
            <label class="cr-toggle" for="cr-hours-enabled">
                <input id="cr-hours-enabled" class="cr-switch" type="checkbox" name="hours_enabled" value="1" @if ($form['hours_enabled'] === '1') checked @endif>
                <span>{{ __('Also treat time outside these weekly hours as closed') }}</span>
            </label>
            <div class="cr-hours-grid {{ $form['hours_enabled'] === '1' ? '' : 'is-off' }}" id="cr-hours-grid">
                <table class="cr-hours">
                    @foreach ($days as $d => $day_name)
                        @php $isOpen = $form['hours'][$d]['open'] === '1'; @endphp
                        <tr class="{{ $isOpen ? '' : 'is-closed' }}" data-day="{{ $d }}">
                            <th scope="row">{{ __($day_name) }}</th>
                            <td class="cr-daystate">
                                <label class="cr-toggle" for="cr-open-{{ $d }}">
                                    <input type="checkbox" class="cr-switch cr-day-open" name="hours[{{ $d }}][open]" value="1" id="cr-open-{{ $d }}" @if ($isOpen) checked @endif aria-label="{{ __(':day: open', ['day' => __($day_name)]) }}">
                                    <span class="cr-day-word" aria-hidden="true">{{ $isOpen ? __('Open') : __('Closed') }}</span>
                                </label>
                            </td>
                            <td><input type="time" class="form-control input-sm cr-from" name="hours[{{ $d }}][from]" value="{{ $form['hours'][$d]['from'] }}" aria-label="{{ __($day_name) }} {{ __('opens') }}"></td>
                            <td class="cr-to">{{ __('to') }}</td>
                            <td><input type="time" class="form-control input-sm cr-until" name="hours[{{ $d }}][to]" value="{{ $form['hours'][$d]['to'] }}" aria-label="{{ __($day_name) }} {{ __('closes') }}"></td>
                            <td class="cr-span"></td>
                        </tr>
                    @endforeach
                </table>
                <div class="cr-hours-tools">
                    <button type="button" class="btn btn-link btn-sm cr-pl0" id="cr-copy-monday">{{ __('Use Monday\'s hours for every open day') }}</button>
                    <span class="sr-only" id="cr-hours-live" aria-live="polite"></span>
                </div>
            </div>
        </div>
    </section>

    <section class="cr-card" aria-labelledby="cr-h-message">
        <div class="cr-card-head">
            <div>
                <h2 id="cr-h-message">{{ __('The notice') }}</h2>
                <p>{{ __('What the customer receives. Scripts, styles and forms are removed when saving.') }}</p>
            </div>
        </div>
        <div class="cr-card-body">
            <div class="cr-field">
                <label for="cr-subject" class="cr-label">{{ __('Subject') }} <span class="cr-count" id="cr-subject-count" data-max="{{ $max_subject }}"></span></label>
                <input id="cr-subject" type="text" class="form-control cr-var-target" name="subject" maxlength="{{ $max_subject }}" value="{{ $form['subject'] }}">
            </div>
            <div class="cr-field">
                <label for="cr-body" class="cr-label">{{ __('Message (HTML)') }} <span class="cr-count" id="cr-body-count" data-max="{{ $max_body }}"></span></label>
                <textarea id="cr-body" class="form-control cr-body cr-var-target" name="body" rows="7">{{ $form['body'] }}</textarea>
            </div>
            <div class="cr-label" id="cr-vars-title">{{ __('Variables: click one to insert it where the cursor is') }}</div>
            <table class="cr-vars" aria-labelledby="cr-vars-title">
                @foreach ($variables as $v)
                    <tr>
                        <td><button type="button" class="cr-var" data-var="{{ '{'.$v.'}' }}" aria-label="{{ __('Insert :var', ['var' => '{'.$v.'}']) }}"><i class="glyphicon glyphicon-plus" aria-hidden="true"></i>{{ '{'.$v.'}' }}</button></td>
                        <td class="cr-muted">{{ $varHelp[$v] ?? '' }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    </section>

    <section class="cr-card" aria-labelledby="cr-h-preview" id="cr-preview-card">
        <div class="cr-card-head">
            <div>
                <h2 id="cr-h-preview">{{ __('Preview') }}</h2>
                <p>{{ __('See the notice a customer would get at a chosen moment, using the values in this form. Nothing is saved.') }}</p>
            </div>
        </div>
        <div class="cr-card-body">
            <div class="cr-preview-controls">
                <div>
                    <label for="cr-preview-at" class="cr-label">{{ __('If a customer writes at') }}</label>
                    <input id="cr-preview-at" type="datetime-local" class="form-control input-sm" name="preview_at" value="{{ $preview_at }}">
                </div>
                <button type="submit" class="btn btn-default btn-sm" id="cr-preview-btn" formaction="{{ route('closurereply.preview', ['id' => $mailbox->id]) }}"><i class="glyphicon glyphicon-eye-open" aria-hidden="true"></i> {{ __('Preview') }}</button>
            </div>

            @if ($preview)
                <div class="cr-result" id="cr-preview" tabindex="-1">
                    <div class="cr-label">{{ __('Preview for :at (not saved)', ['at' => $preview['at']]) }}</div>
                    @if ($preview['nothing_scheduled'])
                        <div class="cr-status cr-status-none"><i class="glyphicon glyphicon-info-sign" aria-hidden="true"></i><span>{{ __('Nothing is scheduled: no closures and no office hours. The module does nothing for this mailbox.') }}</span></div>
                    @elseif (!$preview['closed'])
                        <div class="cr-status cr-status-open" id="cr-preview-open"><i class="glyphicon glyphicon-ok-circle" aria-hidden="true"></i><span>{{ __('Open at this time. No closed notice would be sent; core\'s Auto Reply works as usual.') }}</span></div>
                    @else
                        <div class="cr-status cr-status-closed">
                            <i class="glyphicon glyphicon-time" aria-hidden="true"></i>
                            <span>{{ __('Closed at this time. Reopens') }} <strong id="cr-preview-reopen">{{ $preview['reopen'] ?? __('no open time found in the next three years') }}</strong>@if ($preview['label'] !== '') ({{ $preview['label'] }})@endif.</span>
                        </div>
                        <div class="cr-mail" aria-label="{{ __('The notice as the customer would see it') }}">
                            <div class="cr-mail-meta">
                                <div><span>{{ __('From') }}</span>{{ $mailbox->name }}</div>
                                <div><span>{{ __('Subject') }}</span><strong id="cr-preview-subject">{{ $preview['subject'] }}</strong></div>
                            </div>
                            {{-- The body was sanitised with core's purifier when it was rendered. --}}
                            <div class="cr-mail-body" id="cr-preview-body">{!! $preview['body'] !!}</div>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </section>

    <div class="cr-savebar">
        <button type="submit" class="btn btn-primary" id="cr-save">{{ __('Save') }}</button>
        <span class="cr-dirty {{ $unsaved ? 'is-on' : '' }}" id="cr-dirty" role="status"><i class="glyphicon glyphicon-pencil" aria-hidden="true"></i>{{ __('You have unsaved changes.') }}</span>
    </div>
</form>

<aside class="cr-side" aria-label="{{ __('Schedule') }}">
    <section class="cr-card" aria-labelledby="cr-h-upcoming">
        <div class="cr-card-head"><h2 id="cr-h-upcoming">{{ __('Closures coming up') }}</h2></div>
        <div class="cr-card-body">
            @if (!$upcoming)
                <p class="cr-muted cr-m0">{{ __('No closures ahead.') }}</p>
            @else
                <ul class="cr-upcoming">
                    @foreach ($upcoming as $u)
                        @php
                            $sameYear = $u['s']->format('Y') === $u['e']->format('Y');
                            $range = $u['len'] === 1 ? $u['s']->format('D, M j, Y') : $u['s']->format($sameYear ? 'D, M j' : 'D, M j, Y') . ' ' . __('to') . ' ' . $u['e']->format('D, M j, Y');
                            $startsIn = $todayObj ? (int) $todayObj->diff($u['s'])->format('%r%a') : null;
                        @endphp
                        <li>
                            <span class="cr-up-label">{{ $u['label'] !== '' ? $u['label'] : __('Closure') }}</span>
                            <span class="cr-up-dates">{{ $range }}</span>
                            <span class="cr-chip cr-chip-neutral">{{ $daysText($u['len']) }}</span>
                            @if ($startsIn !== null)
                                @if ($startsIn <= 0)
                                    <span class="cr-chip cr-chip-now"><i class="glyphicon glyphicon-time" aria-hidden="true"></i>{{ __('Closed now') }}</span>
                                @elseif ($startsIn === 1)
                                    <span class="cr-chip cr-chip-soon">{{ __('Starts tomorrow') }}</span>
                                @else
                                    <span class="cr-chip cr-chip-neutral">{{ __('Starts in :n days', ['n' => $startsIn]) }}</span>
                                @endif
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($past)
                <p class="cr-help">{{ $past === 1 ? __('1 past closure is not shown.') : __(':n past closures are not shown.', ['n' => $past]) }}</p>
            @endif
        </div>
    </section>

    <section class="cr-card" aria-labelledby="cr-h-next">
        <div class="cr-card-head">
            <div>
                <h2 id="cr-h-next">{{ __('Next changes') }}</h2>
                <p>{{ $preview ? __('Next :n changes after the preview time', ['n' => 10]) : __('Next :n changes (saved settings)', ['n' => 10]) }}</p>
            </div>
        </div>
        <div class="cr-card-body">
            @if (!$timezone_valid)
                <p class="cr-muted">{{ __('Not available: invalid time zone.') }}</p>
            @elseif ($nothing_scheduled)
                <p id="cr-nothing" class="cr-muted">{{ __('Nothing is scheduled: no closures and no office hours. The module does nothing for this mailbox.') }}</p>
            @elseif (!$transitions)
                <p class="cr-muted">{{ __('No changes found.') }}</p>
            @else
                <ol class="cr-timeline" id="cr-transitions">
                    @foreach ($transitions as $t)
                        <li class="{{ $t['open'] ? 'cr-trans-open' : 'cr-trans-closed' }}" title="{{ $t['at'] }}">
                            <span class="cr-dot" aria-hidden="true"></span>
                            <span class="cr-tl-kind">{{ $t['open'] ? __('Opens') : __('Closes') }}</span>
                            <span class="cr-tl-when">{{ $t['day'] ?? $t['at'] }}@if (isset($t['time'])), {{ $t['time'] }}@endif</span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    </section>
</aside>
</div>
</div>

<template id="cr-row-template">
    <tr class="cr-closure-row">
        <td><input type="date" class="form-control input-sm cr-start" data-name="start" aria-label="{{ __('First day') }}"></td>
        <td><input type="date" class="form-control input-sm cr-end" data-name="end" aria-label="{{ __('Last day (inclusive)') }}"></td>
        <td><input type="text" class="form-control input-sm" data-name="label" maxlength="{{ $max_label }}" placeholder="{{ __('For example: Winter break') }}" aria-label="{{ __('Label (optional)') }}"></td>
        <td class="cr-len" aria-live="polite"></td>
        <td class="cr-x"><button type="button" class="btn cr-icon-btn cr-remove" aria-label="{{ __('Remove this closure') }}" title="{{ __('Remove') }}"><i class="glyphicon glyphicon-trash" aria-hidden="true"></i></button></td>
    </tr>
</template>

<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    var form = document.getElementById('cr-form');
    var body = document.querySelector('#cr-closures tbody');
    if (!form || !body) { return; }
    var T = {!! json_encode([
        'day' => __('1 day'),
        'days' => __(':n days'),
        'endBefore' => __('Ends before it starts'),
        'removed' => __('Closure removed.'),
        'added' => __('New closure row added.'),
        'open' => __('Open'),
        'closed' => __('Closed'),
        'on' => __('On'),
        'off' => __('Off'),
        'hours' => __(':h h'),
        'copied' => __('Monday\'s hours copied to every open day.'),
        'chars' => __(':n of :max characters'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
    var dirty = document.getElementById('cr-dirty');
    function markDirty() { if (dirty) { dirty.classList.add('is-on'); } }
    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);

    // Closure rows.
    var next = body.querySelectorAll('tr').length;
    var live = document.getElementById('cr-closure-live');
    function parse(v) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(v)) { return null; }
        var p = v.split('-');
        return Date.UTC(+p[0], +p[1] - 1, +p[2]);
    }
    function length(row) {
        var cell = row.querySelector('.cr-len');
        var s = parse(row.querySelector('.cr-start').value);
        var e = parse(row.querySelector('.cr-end').value);
        cell.innerHTML = '';
        if (s === null || e === null) { return; }
        var chip = document.createElement('span');
        if (e < s) {
            chip.className = 'cr-chip cr-chip-bad';
            var i = document.createElement('i');
            i.className = 'glyphicon glyphicon-exclamation-sign';
            i.setAttribute('aria-hidden', 'true');
            chip.appendChild(i);
            chip.appendChild(document.createTextNode(T.endBefore));
        } else {
            var n = Math.round((e - s) / 86400000) + 1;
            chip.className = 'cr-chip cr-chip-neutral';
            chip.textContent = n === 1 ? T.day : T.days.replace(':n', n);
        }
        cell.appendChild(chip);
    }
    function bind(row) {
        row.querySelectorAll('.cr-start, .cr-end').forEach(function (i) {
            i.addEventListener('change', function () { length(row); });
            i.addEventListener('input', function () { length(row); });
        });
        row.querySelector('.cr-remove').addEventListener('click', function () {
            var rows = Array.prototype.slice.call(body.querySelectorAll('tr'));
            var idx = rows.indexOf(row);
            if (rows.length > 1) {
                row.parentNode.removeChild(row);
                var target = rows[idx + 1] || rows[idx - 1];
                target.querySelector('input').focus();
            } else {
                row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
                length(row);
                row.querySelector('input').focus();
            }
            if (live) { live.textContent = T.removed; }
            markDirty();
        });
        length(row);
    }
    body.querySelectorAll('tr').forEach(bind);
    document.getElementById('cr-add-closure').addEventListener('click', function () {
        var tpl = document.getElementById('cr-row-template');
        var row = document.importNode(tpl.content, true).querySelector('tr');
        row.querySelectorAll('input').forEach(function (i) {
            i.name = 'closures[' + next + '][' + i.getAttribute('data-name') + ']';
        });
        next++;
        body.appendChild(row);
        bind(row);
        row.querySelector('input').focus();
        if (live) { live.textContent = T.added; }
        markDirty();
    });

    // Switch labels.
    var enabled = document.getElementById('cr-enabled');
    var enabledState = document.getElementById('cr-enabled-state');
    enabled.addEventListener('change', function () {
        enabledState.textContent = enabled.checked ? T.on : T.off;
        enabledState.className = 'cr-state ' + (enabled.checked ? 'cr-state-on' : 'cr-state-off');
    });
    var hoursOn = document.getElementById('cr-hours-enabled');
    var grid = document.getElementById('cr-hours-grid');
    hoursOn.addEventListener('change', function () { grid.classList.toggle('is-off', !hoursOn.checked); });

    // Office hours rows.
    function minutes(v) { var m = /^(\d{2}):(\d{2})/.exec(v); return m ? (+m[1]) * 60 + (+m[2]) : null; }
    function dayRow(tr) {
        var box = tr.querySelector('.cr-day-open');
        var span = tr.querySelector('.cr-span');
        tr.classList.toggle('is-closed', !box.checked);
        tr.querySelector('.cr-day-word').textContent = box.checked ? T.open : T.closed;
        var a = minutes(tr.querySelector('.cr-from').value);
        var b = minutes(tr.querySelector('.cr-until').value);
        span.textContent = (box.checked && a !== null && b !== null && b > a) ? T.hours.replace(':h', String(Math.round((b - a) / 6) / 10)) : '';
    }
    document.querySelectorAll('.cr-hours tr').forEach(function (tr) {
        tr.querySelectorAll('input').forEach(function (i) {
            i.addEventListener('change', function () { dayRow(tr); });
            i.addEventListener('input', function () { dayRow(tr); });
        });
        dayRow(tr);
    });
    document.getElementById('cr-copy-monday').addEventListener('click', function () {
        var mon = document.querySelector('.cr-hours tr[data-day="1"]');
        var from = mon.querySelector('.cr-from').value;
        var to = mon.querySelector('.cr-until').value;
        document.querySelectorAll('.cr-hours tr').forEach(function (tr) {
            if (tr.querySelector('.cr-day-open').checked) {
                tr.querySelector('.cr-from').value = from;
                tr.querySelector('.cr-until').value = to;
                dayRow(tr);
            }
        });
        var hl = document.getElementById('cr-hours-live');
        if (hl) { hl.textContent = T.copied; }
        markDirty();
    });

    // Character counts.
    function counter(field, out) {
        var max = +out.getAttribute('data-max');
        var update = function () {
            var n = field.value.length;
            out.textContent = T.chars.replace(':n', n).replace(':max', max);
            out.classList.toggle('is-over', n > max);
        };
        field.addEventListener('input', update);
        update();
    }
    counter(document.getElementById('cr-subject'), document.getElementById('cr-subject-count'));
    counter(document.getElementById('cr-body'), document.getElementById('cr-body-count'));

    // Variable buttons insert at the cursor of the last field used (the message by default).
    var target = document.getElementById('cr-body');
    document.querySelectorAll('.cr-var-target').forEach(function (f) {
        f.addEventListener('focus', function () { target = f; });
    });
    document.querySelectorAll('.cr-var').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var v = btn.getAttribute('data-var');
            var s = target.selectionStart != null ? target.selectionStart : target.value.length;
            var e = target.selectionEnd != null ? target.selectionEnd : s;
            target.value = target.value.slice(0, s) + v + target.value.slice(e);
            target.focus();
            target.setSelectionRange(s + v.length, s + v.length);
            target.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    // After a preview, bring the result into view.
    var result = document.getElementById('cr-preview');
    if (result) { result.scrollIntoView({ block: 'center' }); result.focus({ preventScroll: true }); }
})();
</script>
