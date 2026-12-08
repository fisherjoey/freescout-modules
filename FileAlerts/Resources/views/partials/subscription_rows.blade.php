{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $fa_rows = [
        ['event' => \Modules\FileAlerts\Services\Notifier::EVENT_POOL, 'id' => 'fa-subs-pool',
         'mine' => __('A file I can take lands in a pool stage'),
         'theirs' => __(':person can take a file that lands in a pool stage', ['person' => $person ?? '']),
         'help' => __('These alerts always appear in the notifications bell. Untick Email to stop the emails.')],
        ['event' => \Modules\FileAlerts\Services\Notifier::EVENT_DIGEST, 'id' => 'fa-subs-digest',
         'mine' => __('My daily list of late, due soon and stuck files'),
         'theirs' => __('Daily list of late, due soon and stuck files for :person', ['person' => $person ?? '']),
         'help' => __('Sent on weekday mornings, only when there is something on it. The bell still shows it.')],
    ];
@endphp
@foreach ($fa_rows as $fa)
<tr class="fa-subs">
    <td>
        <span id="{{ $fa['id'] }}-label">{{ !empty($person) ? $fa['theirs'] : $fa['mine'] }}</span>
        <br/><small class="fa-subs-help">{{ $fa['help'] }}</small>
    </td>
    <td class="subs-cb subscriptions-email"><input type="checkbox" @include('users/is_subscribed', ['medium' => App\Subscription::MEDIUM_EMAIL, 'event' => $fa['event'], 'subscriptions' => $subscriptions]) name="{{ $subscriptions_formname }}[{{ App\Subscription::MEDIUM_EMAIL }}][]" value="{{ $fa['event'] }}" aria-labelledby="{{ $fa['id'] }}-label" aria-describedby="{{ $fa['id'] }}-email"><span class="sr-only" id="{{ $fa['id'] }}-email">{{ __('Email') }}</span></td>
    <td class="text-center fa-subs-na" title="{{ __('Not available for file alerts') }}"><span aria-hidden="true">-</span><span class="sr-only">{{ __('Not available for file alerts') }}</span></td>
    <td class="text-center fa-subs-na" title="{{ __('Not available for file alerts') }}"><span aria-hidden="true">-</span><span class="sr-only">{{ __('Not available for file alerts') }}</span></td>
</tr>
@endforeach
