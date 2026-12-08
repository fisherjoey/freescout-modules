{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<tr class="fs-mention-subs">
    <td>
        <span id="fs-mention-subs-label">
        @if (!empty($person))
            {{ __(':person is @mentioned in a note', ['person' => $person]) }}
        @else
            {{ __('I am @mentioned in a note') }}
        @endif
        </span>
        <br/><small class="fs-mention-subs-help">{{ __('Mentions always appear in the notifications bell. Untick Email to stop the emails.') }}</small>
    </td>
    <td class="subs-cb subscriptions-email"><input type="checkbox" @include('users/is_subscribed', ['medium' => App\Subscription::MEDIUM_EMAIL, 'event' => Modules\Mentions\Services\MentionService::EVENT_MENTIONED, 'subscriptions' => $subscriptions]) name="{{ $subscriptions_formname }}[{{ App\Subscription::MEDIUM_EMAIL }}][]" value="{{ Modules\Mentions\Services\MentionService::EVENT_MENTIONED }}" aria-labelledby="fs-mention-subs-label" aria-describedby="fs-mention-subs-email"><span class="sr-only" id="fs-mention-subs-email">{{ __('Email') }}</span></td>
    <td class="text-center fs-mention-subs-na" title="{{ __('Not available for mentions') }}"><span aria-hidden="true">-</span><span class="sr-only">{{ __('Not available for mentions') }}</span></td>
    <td class="text-center fs-mention-subs-na" title="{{ __('Not available for mentions') }}"><span aria-hidden="true">-</span><span class="sr-only">{{ __('Not available for mentions') }}</span></td>
</tr>
