{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<tr>
    <td>
        @if (!empty($person))
            {{ __(':person is @mentioned in a note', ['person' => $person]) }}
        @else
            {{ __('I am @mentioned in a note') }}
        @endif
        <br/><small class="text-help">{{ __('Mentions always appear in the notifications menu.') }}</small>
    </td>
    <td class="subs-cb subscriptions-email"><input type="checkbox" @include('users/is_subscribed', ['medium' => App\Subscription::MEDIUM_EMAIL, 'event' => Modules\Mentions\Services\MentionService::EVENT_MENTIONED, 'subscriptions' => $subscriptions]) name="{{ $subscriptions_formname }}[{{ App\Subscription::MEDIUM_EMAIL }}][]" value="{{ Modules\Mentions\Services\MentionService::EVENT_MENTIONED }}"></td>
    <td class="text-center text-help">&ndash;</td>
    <td class="text-center text-help">&ndash;</td>
</tr>
