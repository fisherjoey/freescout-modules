@php
    $maxReplies = max(1, max(array_merge([0], array_column($data, 'replies'))));
    $maxClosed = max(1, max(array_merge([0], array_column($data, 'closed'))));
    $bar = function ($v, $max) { return $v > 0 ? max(2, round($v / $max * 100, 1)) : 0; };
@endphp
<section class="rp-card" aria-labelledby="rp-wl-title">
    <div class="rp-card-head">
        <h3 class="rp-card-title" id="rp-wl-title">{{ __('Who is handling what') }}</h3>
        <p class="rp-card-note">{{ __('Bars compare people within each column.') }}</p>
    </div>
    @if (!count($data))
        <div class="rp-empty">
            <i class="glyphicon glyphicon-user" aria-hidden="true"></i>
            <strong>{{ __('No users') }}</strong>
            {{ __('There is nobody to report on yet.') }}
        </div>
    @else
        <table class="rp-table">
            <thead>
                <tr>
                    <th scope="col">{{ __('Person') }}</th>
                    <th scope="col" class="rp-n">{{ __('Assigned now (open)') }}</th>
                    <th scope="col" style="width:26%">{{ __('Replies sent') }}</th>
                    <th scope="col" style="width:26%">{{ __('Closed') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($data as $r)
                <tr>
                    <td>{{ $r['name'] }} <span class="rp-sub">{{ $r['email'] }}</span></td>
                    <td class="rp-n"><span class="rp-bar-num">{{ number_format($r['assigned']) }}</span></td>
                    <td><span class="rp-bar-cell">@if ($r['replies'] > 0)<span class="rp-bar" style="width:{{ $bar($r['replies'], $maxReplies) * 0.8 }}%" aria-hidden="true"></span>@endif<span class="rp-bar-num {{ $r['replies'] ? '' : 'rp-bar-zero' }}">{{ number_format($r['replies']) }}</span></span></td>
                    <td><span class="rp-bar-cell">@if ($r['closed'] > 0)<span class="rp-bar" style="width:{{ $bar($r['closed'], $maxClosed) * 0.8 }}%" aria-hidden="true"></span>@endif<span class="rp-bar-num {{ $r['closed'] ? '' : 'rp-bar-zero' }}">{{ number_format($r['closed']) }}</span></span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
<p class="rp-foot">{{ __('"Assigned now" counts Active and Pending conversations assigned to the person today, whatever the period. Replies and closures are counted in the period.') }}</p>
