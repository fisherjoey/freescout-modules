{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@if ($errors->has('ticketnumber'))
    <div class="alert alert-danger">
        @foreach ($errors->get('ticketnumber') as $message)
            <div>{{ $message }}</div>
        @endforeach
    </div>
@endif

<form class="form-horizontal margin-top" method="POST" action="{{ route('ticketnumber.save', ['id' => $mailbox->id]) }}">
    {{ csrf_field() }}

    <div class="form-group">
        <label for="tn-format" class="col-sm-2 control-label">{{ __('Format') }}</label>
        <div class="col-sm-6">
            <input id="tn-format" type="text" class="form-control input-sized" name="format" maxlength="{{ $max_format_length }}" value="{{ old('format', $format) }}" placeholder="CC-{number:5}">
            <p class="form-help">
                {{ __('Leave empty to stop issuing references in this mailbox. Existing references stay.') }}<br>
                {{ __('Tokens') }}: <code>{number}</code>, <code>{number:5}</code> ({{ __('zero-padded to 5 digits') }}), <code>{YYYY}</code>, <code>{YY}</code>, <code>{MM}</code>, <code>{mailbox}</code> ({{ __('mailbox ID') }}).
                {{ __('Other characters: letters, digits and . _ / -') }}
                @if ($preview)<br>{{ __('Next reference') }}: <strong>{{ $preview }}</strong>@endif
            </p>
        </div>
    </div>

    <div class="form-group">
        <label for="tn-next" class="col-sm-2 control-label">{{ __('Next number') }}</label>
        <div class="col-sm-6">
            <input id="tn-next" type="number" class="form-control input-sized" name="next_number" min="{{ $next_number }}" max="{{ $max_number }}" value="{{ old('next_number') }}" placeholder="{{ $next_number }}">
            <p class="form-help">{{ __('Optional. Currently :number. It can only be raised, so a number is never issued twice.', ['number' => $next_number]) }}</p>
        </div>
    </div>

    <div class="form-group">
        <label for="tn-customer-subject" class="col-sm-2 control-label">{{ __('Customer emails') }}</label>
        <div class="col-sm-6">
            <div class="checkbox"><label><input id="tn-customer-subject" type="checkbox" name="customer_subject" value="1" @if (old('_token') ? old('customer_subject') : $customer_subject) checked @endif> {{ __('Add the reference to the subject, as in "Re: Your return [CC-00042]"') }}</label></div>
        </div>
    </div>

    <div class="form-group">
        <label for="tn-match-subject" class="col-sm-2 control-label">{{ __('Reply matching') }}</label>
        <div class="col-sm-6">
            <div class="checkbox"><label><input id="tn-match-subject" type="checkbox" name="match_subject" value="1" @if (old('_token') ? old('match_subject') : $match_subject) checked @endif> {{ __('When a customer reply has no usable mail headers, match it by the [reference] in its subject') }}</label></div>
            <p class="form-help">{{ __('Off by default. A reference in a subject is easy to guess, so a match is only made when the From address is the conversation\'s customer, and the To and Cc of the reply are ignored. Anyone who can send mail with the customer\'s From address (for example because the customer\'s domain does not enforce DMARC) could still add a message to that customer\'s conversation. Leave this off unless replies without headers are a real problem.') }}</p>
        </div>
    </div>

    <div class="form-group margin-top">
        <div class="col-sm-6 col-sm-offset-2">
            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
        </div>
    </div>
</form>
