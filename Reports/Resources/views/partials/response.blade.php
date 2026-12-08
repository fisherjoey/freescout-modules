@php
    $fr = $data['first_reply'];
    $cl = $data['close'];
    $fmt = function ($h) { return $h === null ? __('n/a') : number_format($h, 2) . ' h'; };
    $conv = function ($n) { return $n === 1 ? __('1 conversation') : __(':n conversations', ['n' => number_format($n)]); };
@endphp
<div class="rp-split">
    <section class="rp-card" aria-labelledby="rp-rt-plain">
        <h3 class="rp-card-title" id="rp-rt-plain">{{ __('In plain words') }}</h3>
        <ul class="rp-plain">
            @if ($fr['count'] > 0)
                <li>{!! __('Half of the customers who wrote in got a first reply within <b>:h hours</b>.', ['h' => e(number_format($fr['median_hours'], 2))]) !!}</li>
                <li>{!! __('Nine in ten got one within <b>:h hours</b>.', ['h' => e(number_format($fr['p90_hours'], 2))]) !!}</li>
            @else
                <li>{{ __('No conversation started by a customer in this period has had a reply yet.') }}</li>
            @endif
            <li>
                @if ($fr['awaiting'] > 0)
                    {!! __('<b>:n</b> of them are still waiting for a first reply.', ['n' => e(number_format($fr['awaiting']))]) !!}
                @else
                    {{ __('No customer from this period is waiting for a first reply.') }}
                @endif
            </li>
            <li>
                @if ($cl['count'] > 0)
                    {!! __('Half of the conversations closed in this period were closed within <b>:h hours</b> of being opened.', ['h' => e(number_format($cl['median_hours'], 2))]) !!}
                @else
                    {{ __('No conversations were closed in this period.') }}
                @endif
            </li>
        </ul>
    </section>
    <section class="rp-card" aria-labelledby="rp-rt-table">
        <h3 class="rp-card-title" id="rp-rt-table">{{ __('The numbers') }}</h3>
        <table class="rp-table">
            <thead><tr><th scope="col">{{ __('Measure') }}</th><th scope="col" class="rp-n">{{ __('Hours') }}</th><th scope="col" class="rp-n">{{ __('Based on') }}</th></tr></thead>
            <tbody>
                <tr><td>{{ __('Time to first reply, median') }}</td><td class="rp-n">{{ $fmt($fr['median_hours']) }}</td><td class="rp-n">{{ $conv($fr['count']) }}</td></tr>
                <tr><td>{{ __('Time to first reply, 90th percentile') }}</td><td class="rp-n">{{ $fmt($fr['p90_hours']) }}</td><td class="rp-n">{{ $conv($fr['count']) }}</td></tr>
                <tr><td>{{ __('Still awaiting a first reply') }}</td><td class="rp-n"><span class="rp-muted" aria-label="{{ __('not applicable') }}">-</span></td><td class="rp-n">{{ $conv($fr['awaiting']) }}</td></tr>
                <tr><td>{{ __('Time to close, median') }}</td><td class="rp-n">{{ $fmt($cl['median_hours']) }}</td><td class="rp-n">{{ $conv($cl['count']) }}</td></tr>
            </tbody>
        </table>
    </section>
</div>
<p class="rp-foot">
    {{ __('First reply: conversations a customer started in this period, from creation to the first reply a team member sent. Notes do not count.') }}
    {{ __('Time to close: conversations closed in this period that are still closed, from creation to closing.') }}
    {{ __('All times are calendar hours, not business hours.') }}
</p>
