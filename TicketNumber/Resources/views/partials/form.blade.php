{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $formatValue = old('format', $format);
    $customerOn = old('_token') ? (bool) old('customer_subject') : (bool) $customer_subject;
    $matchOn = old('_token') ? (bool) old('match_subject') : (bool) $match_subject;
    $tokens = [
        ['{number}', __('The mailbox\'s next number, as is'), (string) $next_number],
        ['{number:5}', __('The same number, padded with zeros to 5 digits (any width from 1 to 10)'), str_pad((string) $next_number, 5, '0', STR_PAD_LEFT)],
        ['{YYYY}', __('Year the reference is issued'), $date_parts['YYYY']],
        ['{YY}', __('Year, two digits'), $date_parts['YY']],
        ['{MM}', __('Month, two digits'), $date_parts['MM']],
        ['{mailbox}', __('This mailbox\'s ID'), (string) (int) $mailbox->id],
    ];
    $jsFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
@endphp
<style {!! \Helper::cspNonceAttr() !!}>
.tn { --tn-ink: #253540; --tn-ink-2: #566675; --tn-hair: #e1e7ec; --tn-line: #cdd6de; color: var(--tn-ink); max-width: 800px; margin-top: 16px; }
.tn *:focus-visible { outline: 2px solid #0068bd; outline-offset: 2px; }
.tn-card { border: 1px solid var(--tn-hair); border-radius: 4px; background: #fff; margin-bottom: 16px; }
.tn-card-head { padding: 14px 18px 0; display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
.tn-card-head h2 { font-size: 15.5px; font-weight: 600; margin: 0 0 3px; }
.tn-card-head p { font-size: 13px; color: var(--tn-ink-2); margin: 0; }
.tn-card-body { padding: 12px 18px 16px; }
.tn-label { display: block; font-size: 12.5px; font-weight: 600; color: var(--tn-ink-2); margin: 0 0 5px; }
.tn-help { font-size: 13px; color: var(--tn-ink-2); margin: 8px 0 0; line-height: 1.5; }
.tn-mono { font-family: Menlo, Consolas, "Liberation Mono", monospace; }
.tn-format-row { display: grid; grid-template-columns: minmax(0, 1fr) 260px; gap: 16px; align-items: start; }
.tn-format-row .form-control { font-size: 14px; height: 36px; }
.tn-next { border: 1px solid var(--tn-hair); background: #f5f8fa; border-radius: 4px; padding: 9px 12px; min-height: 62px; }
.tn-next-ref { font-size: 19px; font-weight: 600; letter-spacing: .01em; overflow-wrap: anywhere; color: #0b4f8a; }
.tn-next-none { font-size: 13px; color: var(--tn-ink-2); }
.tn-problems { list-style: none; margin: 8px 0 0; padding: 0; font-size: 13px; color: #9b1f1b; }
.tn-problems li { display: flex; gap: 6px; align-items: baseline; }
.tn-problems .glyphicon { font-size: 11px; top: 1px; }
.tn-tokens { width: 100%; border-collapse: collapse; margin-top: 14px; font-size: 13px; }
.tn-tokens th { font-size: 12.5px; font-weight: 600; color: var(--tn-ink-2); text-align: left; padding: 0 10px 6px 0; border-bottom: 1px solid var(--tn-line); }
.tn-tokens td { padding: 6px 10px 6px 0; border-top: 1px solid #edf1f4; vertical-align: middle; }
.tn-tokens tr:first-child td { border-top: 0; }
.tn-tokens td:first-child { width: 120px; }
.tn-tokens td:last-child { width: 110px; color: var(--tn-ink-2); }
.tn-token { font-family: Menlo, Consolas, "Liberation Mono", monospace; font-size: 12.5px; background: #eef4fb; color: #0b4f8a; border: 1px solid #c4dbf2; border-radius: 4px; padding: 2px 7px; cursor: pointer; }
.tn-token:hover { background: #dcebfa; }
.tn-num { width: 170px; height: 34px; }
.tn-warn-inline { color: #9b1f1b; font-size: 13px; margin-top: 6px; display: none; }
.tn-warn-inline.is-on { display: block; }
.tn-switch { -webkit-appearance: none; appearance: none; width: 36px; height: 20px; border-radius: 999px; background: #b8c3cd; position: relative; margin: 0; cursor: pointer; flex-shrink: 0; transition: background .15s; }
.tn-switch::after { content: ""; position: absolute; top: 2px; left: 2px; width: 16px; height: 16px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(0, 0, 0, .25); transition: transform .15s; }
.tn-switch:checked { background: #0068bd; }
.tn-switch:checked::after { transform: translateX(16px); }
.tn-toggle { display: flex; align-items: flex-start; gap: 10px; font-weight: 400; margin: 0; cursor: pointer; font-size: 13.5px; line-height: 1.45; }
.tn-toggle .tn-switch { margin-top: 1px; }
.tn-state { font-size: 12.5px; font-weight: 600; border-radius: 999px; padding: 1px 9px; border: 1px solid; white-space: nowrap; }
.tn-state-on { color: #6f4700; background: #fff4d9; border-color: #efd38c; }
.tn-state-off { color: #34495a; background: #eef2f5; border-color: #dbe3e9; }
.tn-example { display: inline-block; margin-top: 8px; font-size: 13px; background: #f5f8fa; border: 1px solid var(--tn-hair); border-radius: 4px; padding: 4px 10px; }
.tn-risk { display: none; gap: 10px; align-items: flex-start; margin-top: 12px; padding: 10px 14px; border-radius: 4px; border-left: 3px solid #b97a00; background: #fff8e6; font-size: 13.5px; line-height: 1.5; }
.tn-risk.is-on { display: flex; }
.tn-risk .glyphicon { color: #8a5a00; top: 3px; }
.tn-risk p { margin: 0 0 4px; }
.tn-alert { display: flex; gap: 10px; align-items: baseline; padding: 10px 14px; border-radius: 4px; border-left: 3px solid #b42318; background: #fff7f6; margin: 0 0 14px; font-size: 13.5px; }
.tn-alert .glyphicon { color: #b42318; top: 2px; }
.tn-savebar { position: sticky; bottom: 0; z-index: 3; display: flex; align-items: center; gap: 14px; background: rgba(255, 255, 255, .97); border-top: 1px solid var(--tn-line); padding: 12px 0; }
.tn-savebar .btn-primary { font-weight: 600; padding: 7px 22px; }
.tn-dirty { font-size: 13px; color: #6f4700; display: none; align-items: center; gap: 6px; }
.tn-dirty.is-on { display: inline-flex; }
@media (max-width: 1100px) {
    .tn-format-row { grid-template-columns: minmax(0, 1fr); }
}
</style>

<div class="tn">
@if ($errors->has('ticketnumber'))
    <div class="tn-alert" role="alert">
        <i class="glyphicon glyphicon-exclamation-sign" aria-hidden="true"></i>
        <div>
            <strong>{{ __('Nothing was saved. Please fix these:') }}</strong>
            @foreach ($errors->get('ticketnumber') as $message)
                <div>{{ $message }}</div>
            @endforeach
        </div>
    </div>
@endif

<form method="POST" action="{{ route('ticketnumber.save', ['id' => $mailbox->id]) }}" id="tn-form" data-unsaved="{{ $errors->has('ticketnumber') ? '1' : '' }}">
    {{ csrf_field() }}

    <section class="tn-card" aria-labelledby="tn-h-format">
        <div class="tn-card-head">
            <div>
                <h2 id="tn-h-format">{{ __('Reference format') }}</h2>
                <p>{{ __('How references look in this mailbox, for example CC-00042. FreeScout\'s own conversation numbers never change.') }}</p>
            </div>
        </div>
        <div class="tn-card-body">
            <div class="tn-format-row">
                <div>
                    <label for="tn-format" class="tn-label">{{ __('Format') }}</label>
                    <input id="tn-format" type="text" class="form-control tn-mono" name="format" maxlength="{{ $max_format_length }}" value="{{ $formatValue }}" placeholder="CC-{number:5}" autocomplete="off" spellcheck="false" aria-describedby="tn-format-help tn-problems">
                    <p class="tn-help" id="tn-format-help">{{ __('Leave empty to stop issuing references in this mailbox. Existing references stay.') }} {{ __('Other characters: letters, digits and . _ / -') }}</p>
                    <ul class="tn-problems" id="tn-problems" aria-live="polite"></ul>
                </div>
                <div class="tn-next" aria-live="polite">
                    <span class="tn-label">{{ __('Next reference') }}</span>
                    <div id="tn-preview">
                        @if ($preview)
                            <span class="tn-next-ref tn-mono">{{ $preview }}</span>
                        @else
                            <span class="tn-next-none">{{ __('None. This mailbox shows FreeScout numbers only.') }}</span>
                        @endif
                    </div>
                </div>
            </div>

            <table class="tn-tokens" aria-label="{{ __('Tokens') }}">
                <thead><tr><th scope="col">{{ __('Token') }}</th><th scope="col">{{ __('What it gives') }}</th><th scope="col">{{ __('Today') }}</th></tr></thead>
                <tbody>
                    @foreach ($tokens as $t)
                        <tr>
                            <td><button type="button" class="tn-token" data-token="{{ $t[0] }}" aria-label="{{ __('Insert :token', ['token' => $t[0]]) }}">{{ $t[0] }}</button></td>
                            <td>{{ $t[1] }}</td>
                            <td class="tn-mono">{{ $t[2] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="tn-help">{{ __('Click a token to add it to the format. {number} must appear exactly once.') }}</p>
        </div>
    </section>

    <section class="tn-card" aria-labelledby="tn-h-number">
        <div class="tn-card-head">
            <div>
                <h2 id="tn-h-number">{{ __('Next number') }}</h2>
                <p>{{ __('The next conversation in this mailbox gets number :number.', ['number' => $next_number]) }}</p>
            </div>
        </div>
        <div class="tn-card-body">
            <label for="tn-next" class="tn-label">{{ __('Start the next reference at (optional)') }}</label>
            <input id="tn-next" type="number" class="form-control tn-num" name="next_number" min="{{ $next_number }}" max="{{ $max_number }}" value="{{ old('next_number') }}" placeholder="{{ $next_number }}" data-current="{{ $next_number }}" aria-describedby="tn-next-help">
            <p class="tn-warn-inline" id="tn-next-warn" role="status">{{ __('Use :number or more. The number can only go up.', ['number' => $next_number]) }}</p>
            <p class="tn-help" id="tn-next-help">{{ __('Optional. Currently :number. It can only be raised, so a number is never issued twice.', ['number' => $next_number]) }} {{ __('For example, enter 1000 to start at 1000.') }}</p>
        </div>
    </section>

    <section class="tn-card" aria-labelledby="tn-h-emails">
        <div class="tn-card-head"><div><h2 id="tn-h-emails">{{ __('Customer emails') }}</h2></div></div>
        <div class="tn-card-body">
            <label class="tn-toggle" for="tn-customer-subject">
                <input id="tn-customer-subject" class="tn-switch" type="checkbox" name="customer_subject" value="1" @if ($customerOn) checked @endif>
                <span>{{ __('Add the reference to the subject, as in "Re: Your return [CC-00042]"') }}</span>
            </label>
            <div class="tn-example" id="tn-subject-example" @if (!$preview) hidden @endif>{{ __('Example') }}: <span class="tn-mono" id="tn-subject-sample">Re: Your return [{{ $preview }}]</span></div>
        </div>
    </section>

    <section class="tn-card" aria-labelledby="tn-h-match">
        <div class="tn-card-head">
            <div>
                <h2 id="tn-h-match">{{ __('Reply matching') }}</h2>
                <p>{{ __('Off by default. FreeScout already matches normal replies by their mail headers.') }}</p>
            </div>
            <span class="tn-state {{ $matchOn ? 'tn-state-on' : 'tn-state-off' }}" id="tn-match-state">{{ $matchOn ? __('On') : __('Off') }}</span>
        </div>
        <div class="tn-card-body">
            <label class="tn-toggle" for="tn-match-subject">
                <input id="tn-match-subject" class="tn-switch" type="checkbox" name="match_subject" value="1" @if ($matchOn) checked @endif aria-describedby="tn-match-help">
                <span>{{ __('When a customer reply has no usable mail headers, match it by the [reference] in its subject') }}</span>
            </label>
            <div class="tn-risk {{ $matchOn ? 'is-on' : '' }}" id="tn-risk" role="status">
                <i class="glyphicon glyphicon-warning-sign" aria-hidden="true"></i>
                <div>
                    <p><strong>{{ __('Only turn this on if replies are really going astray.') }}</strong></p>
                    <p>{{ __('A reference in a subject is easy to guess. With this on, someone who can send email that appears to come from your client\'s address could add a message to that client\'s conversation. They still cannot add other people to it.') }}</p>
                </div>
            </div>
            <p class="tn-help" id="tn-match-help">{{ __('Off by default. A reference in a subject is easy to guess, so a match is only made when the From address is the conversation\'s customer, and the To and Cc of the reply are ignored. Anyone who can send mail with the customer\'s From address (for example because the customer\'s domain does not enforce DMARC) could still add a message to that customer\'s conversation. Leave this off unless replies without headers are a real problem.') }}</p>
        </div>
    </section>

    <div class="tn-savebar">
        <button type="submit" class="btn btn-primary" id="tn-save">{{ __('Save') }}</button>
        <span class="tn-dirty {{ $errors->has('ticketnumber') ? 'is-on' : '' }}" id="tn-dirty" role="status"><i class="glyphicon glyphicon-pencil" aria-hidden="true"></i>{{ __('You have unsaved changes.') }}</span>
    </div>
</form>
</div>

<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    var form = document.getElementById('tn-form');
    if (!form) { return; }
    // Mirrors Services/Formatter.php for the live preview only. The server
    // validates and renders the real reference when saving.
    var D = {!! json_encode(['parts' => $date_parts, 'mailbox' => (int) $mailbox->id, 'max' => (int) $max_format_length], $jsFlags) !!};
    var T = {!! json_encode([
        'tooLong' => __('The format is longer than :n characters.', ['n' => $max_format_length]),
        'unknown' => __('Unknown token :token.'),
        'width' => __('Only {number} takes a width, as in {number:5}.'),
        'range' => __('The width in {number:N} must be between 1 and 10.'),
        'chars' => __('Only letters, digits and . _ / - are allowed outside tokens.'),
        'once' => __('The format must contain {number} (or {number:N}) exactly once.'),
        'prefix' => __('Add a prefix or separator (for example "CC-" or "-") so references cannot be mistaken for plain conversation numbers.'),
        'none' => __('None. This mailbox shows FreeScout numbers only.'),
        'invalid' => __('Fix the format to see the next reference.'),
        'on' => __('On'),
        'off' => __('Off'),
    ], $jsFlags) !!};
    var TOKENS = ['number', 'YYYY', 'YY', 'MM', 'mailbox'];
    var input = document.getElementById('tn-format');
    var next = document.getElementById('tn-next');
    var out = document.getElementById('tn-preview');
    var problems = document.getElementById('tn-problems');
    var sample = document.getElementById('tn-subject-sample');
    var sampleBox = document.getElementById('tn-subject-example');
    var dirty = document.getElementById('tn-dirty');
    var current = parseInt(next.getAttribute('data-current'), 10) || 1;
    form.addEventListener('input', function () { dirty.classList.add('is-on'); });
    form.addEventListener('change', function () { dirty.classList.add('is-on'); });

    function check(f) {
        var errs = [];
        if (f.length > D.max) { return [T.tooLong]; }
        var re = /\{([A-Za-z]+)(?::(\d{1,2}))?\}/g, m, numbers = 0;
        while ((m = re.exec(f)) !== null) {
            if (TOKENS.indexOf(m[1]) === -1) { errs.push(T.unknown.replace(':token', '{' + m[1] + '}')); continue; }
            if (m[2] !== undefined && m[1] !== 'number') { errs.push(T.width); }
            if (m[2] !== undefined && (+m[2] < 1 || +m[2] > 10)) { errs.push(T.range); }
            if (m[1] === 'number') { numbers++; }
        }
        var literal = f.replace(/\{([A-Za-z]+)(?::(\d{1,2}))?\}/g, '');
        if (!/^[A-Za-z0-9._\/-]*$/.test(literal)) { errs.push(T.chars); }
        if (numbers !== 1) { errs.push(T.once); }
        if (literal === '' && !errs.length) { errs.push(T.prefix); }
        return errs.filter(function (e, i) { return errs.indexOf(e) === i; });
    }
    function render(f, n) {
        return f.replace(/\{([A-Za-z]+)(?::(\d{1,2}))?\}/g, function (all, name, pad) {
            if (name === 'number') {
                var s = String(n);
                var w = pad ? +pad : 0;
                while (s.length < w) { s = '0' + s; }
                return s;
            }
            if (name === 'mailbox') { return String(D.mailbox); }
            return D.parts[name];
        });
    }
    function show(el) { out.innerHTML = ''; out.appendChild(el); }
    function span(cls, text) { var s = document.createElement('span'); s.className = cls; s.textContent = text; return s; }
    function update() {
        var f = input.value.trim();
        var n = /^\d{1,10}$/.test(next.value.trim()) && +next.value >= current ? +next.value : current;
        document.getElementById('tn-next-warn').classList.toggle('is-on', /^\d+$/.test(next.value.trim()) && +next.value < current);
        problems.innerHTML = '';
        if (f === '') { show(span('tn-next-none', T.none)); sampleBox.hidden = true; return; }
        var errs = check(f);
        if (errs.length) {
            errs.forEach(function (e) {
                var li = document.createElement('li');
                var i = document.createElement('i');
                i.className = 'glyphicon glyphicon-exclamation-sign';
                i.setAttribute('aria-hidden', 'true');
                li.appendChild(i);
                li.appendChild(document.createTextNode(e));
                problems.appendChild(li);
            });
            show(span('tn-next-none', T.invalid));
            sampleBox.hidden = true;
            return;
        }
        var ref = render(f, n);
        show(span('tn-next-ref tn-mono', ref));
        sample.textContent = 'Re: Your return [' + ref + ']';
        sampleBox.hidden = false;
    }
    input.addEventListener('input', update);
    next.addEventListener('input', update);
    document.querySelectorAll('.tn-token').forEach(function (b) {
        b.addEventListener('click', function () {
            var t = b.getAttribute('data-token');
            var s = input.selectionStart != null ? input.selectionStart : input.value.length;
            var e = input.selectionEnd != null ? input.selectionEnd : s;
            input.value = input.value.slice(0, s) + t + input.value.slice(e);
            input.focus();
            input.setSelectionRange(s + t.length, s + t.length);
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });
    var match = document.getElementById('tn-match-subject');
    var state = document.getElementById('tn-match-state');
    match.addEventListener('change', function () {
        document.getElementById('tn-risk').classList.toggle('is-on', match.checked);
        state.textContent = match.checked ? T.on : T.off;
        state.className = 'tn-state ' + (match.checked ? 'tn-state-on' : 'tn-state-off');
    });
    if (input.value.trim() !== '') { update(); }
})();
</script>
