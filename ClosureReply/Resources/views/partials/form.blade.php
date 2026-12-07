{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<style>
    .cr-table td, .cr-table th { padding: 4px 6px; vertical-align: middle; }
    .cr-table input[type=text] { min-width: 220px; }
    .cr-preview { border: 1px solid #d7dfe6; border-radius: 4px; padding: 12px 15px; background: #f8fafb; margin-bottom: 20px; }
    .cr-preview-body { background: #fff; border: 1px solid #e4e9ee; padding: 10px; margin-top: 6px; }
    .cr-trans-closed { color: #a94442; }
    .cr-trans-open { color: #3c763d; }
</style>

@if (!$timezone_valid)
    <div class="alert alert-danger" id="cr-tz-error">
        {{ __('The time zone ":tz" in Manage > Settings is not a valid time zone. No closed notices are sent until it is fixed.', ['tz' => $timezone]) }}
    </div>
@endif

@if ($cr_errors)
    <div class="alert alert-danger" id="cr-errors">
        @foreach ($cr_errors as $message)
            <div>{{ $message }}</div>
        @endforeach
    </div>
@endif

@if ($preview)
    <div class="cr-preview" id="cr-preview">
        <strong>{{ __('Preview for :at (not saved)', ['at' => $preview['at']]) }}</strong>
        @if ($preview['nothing_scheduled'])
            <p>{{ __('Nothing is scheduled: no closures and no office hours. The module does nothing for this mailbox.') }}</p>
        @elseif (!$preview['closed'])
            <p id="cr-preview-open">{{ __('The mailbox is open at this time. No closed notice would be sent; core\'s auto-reply works as usual.') }}</p>
        @else
            <p>{{ __('Closed. Reopens') }}: <strong id="cr-preview-reopen">{{ $preview['reopen'] ?? __('no open time found in the next three years') }}</strong>
                @if ($preview['label'] !== '') ({{ $preview['label'] }})@endif
            </p>
            <div>{{ __('Subject') }}: <strong id="cr-preview-subject">{{ $preview['subject'] }}</strong></div>
            {{-- The body was sanitised with core's purifier when it was rendered. --}}
            <div class="cr-preview-body" id="cr-preview-body">{!! $preview['body'] !!}</div>
        @endif
    </div>
@endif

<form class="form-horizontal margin-top" method="POST" action="{{ route('closurereply.save', ['id' => $mailbox->id]) }}" id="cr-form">
    {{ csrf_field() }}

    <div class="form-group">
        <label for="cr-enabled" class="col-sm-2 control-label">{{ __('Closed notice') }}</label>
        <div class="col-sm-8">
            <div class="checkbox"><label><input id="cr-enabled" type="checkbox" name="enabled" value="1" @if ($form['enabled'] === '1') checked @endif> {{ __('Send a closed notice to customers who start a new conversation while the office is closed') }}</label></div>
            <p class="form-help">
                {{ __('Dates and times use the time zone in Manage > Settings') }}: <strong>{{ $timezone }}</strong>.
                {{ __('Each customer address gets at most one notice per closed period.') }}
                @if ($core_auto_reply)
                    <br>{{ __('This mailbox also has core\'s Auto Reply turned on. While the office is closed the closed notice replaces it, so only one auto-reply goes out. While open, core\'s Auto Reply works as usual.') }}
                @endif
            </p>
        </div>
    </div>

    <div class="form-group">
        <label class="col-sm-2 control-label">{{ __('Closures') }}</label>
        <div class="col-sm-10">
            <table class="cr-table" id="cr-closures">
                <thead><tr><th>{{ __('First day') }}</th><th>{{ __('Last day (inclusive)') }}</th><th>{{ __('Label (optional)') }}</th><th></th></tr></thead>
                <tbody>
                @php $rows = $form['closures']; $rows[] = ['start' => '', 'end' => '', 'label' => '']; @endphp
                @foreach ($rows as $i => $c)
                    <tr class="cr-closure-row">
                        <td><input type="date" class="form-control" name="closures[{{ $i }}][start]" value="{{ $c['start'] }}"></td>
                        <td><input type="date" class="form-control" name="closures[{{ $i }}][end]" value="{{ $c['end'] }}"></td>
                        <td><input type="text" class="form-control" name="closures[{{ $i }}][label]" value="{{ $c['label'] }}" maxlength="{{ $max_label }}"></td>
                        <td><button type="button" class="btn btn-link cr-remove" title="{{ __('Remove') }}">{{ __('Remove') }}</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <button type="button" class="btn btn-default btn-sm" id="cr-add-closure">{{ __('Add closure') }}</button>
            <p class="form-help">{{ __('Whole days. Overlapping closures are combined. A blank row is ignored.') }}</p>
        </div>
    </div>

    <div class="form-group">
        <label for="cr-hours-enabled" class="col-sm-2 control-label">{{ __('Office hours') }}</label>
        <div class="col-sm-10">
            <div class="checkbox"><label><input id="cr-hours-enabled" type="checkbox" name="hours_enabled" value="1" @if ($form['hours_enabled'] === '1') checked @endif> {{ __('Also treat time outside these weekly hours as closed') }}</label></div>
            <table class="cr-table">
                @foreach ($days as $d => $day_name)
                    <tr>
                        <td><label class="checkbox-inline"><input type="checkbox" name="hours[{{ $d }}][open]" value="1" id="cr-open-{{ $d }}" @if ($form['hours'][$d]['open'] === '1') checked @endif> {{ __($day_name) }}</label></td>
                        <td><input type="time" class="form-control" name="hours[{{ $d }}][from]" value="{{ $form['hours'][$d]['from'] }}" aria-label="{{ __($day_name) }} {{ __('opens') }}"></td>
                        <td>{{ __('to') }}</td>
                        <td><input type="time" class="form-control" name="hours[{{ $d }}][to]" value="{{ $form['hours'][$d]['to'] }}" aria-label="{{ __($day_name) }} {{ __('closes') }}"></td>
                    </tr>
                @endforeach
            </table>
            <p class="form-help">{{ __('Unchecked days are closed. Hours cannot cross midnight.') }}</p>
        </div>
    </div>

    <div class="form-group">
        <label for="cr-subject" class="col-sm-2 control-label">{{ __('Subject') }}</label>
        <div class="col-sm-8">
            <input id="cr-subject" type="text" class="form-control" name="subject" maxlength="{{ $max_subject }}" value="{{ $form['subject'] }}">
        </div>
    </div>

    <div class="form-group">
        <label for="cr-body" class="col-sm-2 control-label">{{ __('Message (HTML)') }}</label>
        <div class="col-sm-8">
            <textarea id="cr-body" class="form-control" name="body" rows="8">{{ $form['body'] }}</textarea>
            <p class="form-help">
                {{ __('Variables') }}:
                @foreach ($variables as $v)<code>{{ '{'.$v.'}' }}</code> @endforeach
                <br>{{ __('{reopen_date} is the first open moment after the closed period, for example "Tuesday, January 6, 2026 at 10:00 AM" (the date alone when there are no office hours). {closure_label} is the label of the closure the period runs into, or empty. {customer_first_name} is the customer\'s first name when it is one short plain word, and "there" otherwise.') }}
                <br>{{ __('Scripts, styles and forms are removed when saving.') }}
            </p>
        </div>
    </div>

    <div class="form-group">
        <label for="cr-preview-at" class="col-sm-2 control-label">{{ __('Preview at') }}</label>
        <div class="col-sm-8 form-inline">
            <input id="cr-preview-at" type="datetime-local" class="form-control" name="preview_at" value="{{ $preview_at }}">
            <button type="submit" class="btn btn-default" id="cr-preview-btn" formaction="{{ route('closurereply.preview', ['id' => $mailbox->id]) }}">{{ __('Preview') }}</button>
            <p class="form-help">{{ __('Shows the notice for the values in this form, without saving.') }}</p>
        </div>
    </div>

    <div class="form-group margin-top">
        <div class="col-sm-6 col-sm-offset-2">
            <button type="submit" class="btn btn-primary" id="cr-save">{{ __('Save') }}</button>
        </div>
    </div>
</form>

<div class="row">
    <div class="col-sm-8 col-sm-offset-2">
        <h4>{{ $preview ? __('Next :n changes after the preview time', ['n' => 10]) : __('Next :n changes (saved settings)', ['n' => 10]) }}</h4>
        @if (!$timezone_valid)
            <p>{{ __('Not available: invalid time zone.') }}</p>
        @elseif ($nothing_scheduled)
            <p id="cr-nothing">{{ __('Nothing is scheduled: no closures and no office hours. The module does nothing for this mailbox.') }}</p>
        @elseif (!$transitions)
            <p>{{ __('No changes found.') }}</p>
        @else
            <ol id="cr-transitions">
                @foreach ($transitions as $t)
                    <li class="{{ $t['open'] ? 'cr-trans-open' : 'cr-trans-closed' }}">{{ $t['open'] ? __('Opens') : __('Closes') }}: {{ $t['at'] }}</li>
                @endforeach
            </ol>
        @endif
    </div>
</div>

<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    var body = document.querySelector('#cr-closures tbody');
    var next = body.querySelectorAll('tr').length;
    function bindRemove(row) {
        row.querySelector('.cr-remove').addEventListener('click', function () {
            if (body.querySelectorAll('tr').length > 1) {
                row.parentNode.removeChild(row);
            } else {
                row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
            }
        });
    }
    body.querySelectorAll('tr').forEach(bindRemove);
    document.getElementById('cr-add-closure').addEventListener('click', function () {
        var last = body.querySelector('tr:last-child');
        var row = last.cloneNode(true);
        row.querySelectorAll('input').forEach(function (i) {
            i.name = i.name.replace(/closures\[\d+\]/, 'closures[' + next + ']');
            i.value = '';
        });
        next++;
        body.appendChild(row);
        bindRemove(row);
        row.querySelector('input').focus();
    });
})();
</script>
