@php
    $chart = \Modules\Reports\Services\VolumeChart::build($data['days']);
    $peak = null;
    foreach ($chart['days'] as $d) {
        if ($d['created'] > 0 && ($peak === null || $d['created'] > $peak['created'])) {
            $peak = $d;
        }
    }
    $summaryText = __(':created created, :closed closed in this period.', ['created' => number_format($data['total_created']), 'closed' => number_format($data['total_closed'])]);
@endphp
<section class="rp-card" aria-labelledby="rp-vol-title">
    <div class="rp-card-head">
        <h3 class="rp-card-title" id="rp-vol-title">{{ __('Conversations per day') }}</h3>
        <ul class="rp-legend" aria-label="{{ __('Legend') }}">
            <li><span class="rp-key rp-key-created" aria-hidden="true"></span>{{ __('Created') }}</li>
            <li><span class="rp-key rp-key-closed" aria-hidden="true"></span>{{ __('Closed') }}</li>
        </ul>
    </div>
    <p class="rp-card-note">
        <strong>{{ number_format($data['total_created']) }}</strong> {{ __('created') }}, <strong>{{ number_format($data['total_closed']) }}</strong> {{ __('closed in this period.') }}
        @if ($peak)
            {{ __('Busiest day: :day, with :n created.', ['day' => $peak['long'], 'n' => $peak['created']]) }}
        @endif
    </p>

    @if ($chart['empty'])
        <div class="rp-empty rp-mt">
            <i class="glyphicon glyphicon-stats" aria-hidden="true"></i>
            <strong>{{ __('Nothing to chart') }}</strong>
            {{ __('No conversations were created or closed in this period. Try a longer period or another mailbox.') }}
        </div>
    @else
        <div class="rp-chart-wrap" id="rp-chart-wrap">
            <svg class="rp-chart reports-chart" id="rp-chart" viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" preserveAspectRatio="xMidYMid meet"
                 role="img" tabindex="0" aria-labelledby="rp-chart-title rp-chart-desc">
                <title id="rp-chart-title">{{ __('Conversations created and closed per day') }}</title>
                <desc id="rp-chart-desc">{{ $summaryText }} {{ __('Use the left and right arrow keys to read each day. The same numbers are in the table below the chart.') }}</desc>
                <g aria-hidden="true">
                    @foreach ($chart['ticks'] as $t)
                        <line class="{{ $t['value'] === 0 ? 'rp-axis' : 'rp-grid' }}" x1="{{ $chart['left'] }}" x2="{{ $chart['right'] }}" y1="{{ $t['y'] }}" y2="{{ $t['y'] }}"/>
                        <text class="rp-tick" x="{{ $chart['left'] - 8 }}" y="{{ $t['y'] + 4 }}" text-anchor="end">{{ number_format($t['value']) }}</text>
                    @endforeach
                    @foreach ($chart['days'] as $d)
                        <rect class="rp-band" data-i="{{ $d['i'] }}" x="{{ $d['x0'] }}" y="{{ $chart['top'] }}" width="{{ $d['w'] }}" height="{{ $chart['base'] - $chart['top'] }}"/>
                    @endforeach
                    @if ($chart['mode'] === 'bars')
                        @foreach ($chart['days'] as $d)
                            @if ($d['bars']['created'])<path class="rp-c-created" d="{{ $d['bars']['created'] }}"/>@endif
                            @if ($d['bars']['closed'])<path class="rp-c-closed" d="{{ $d['bars']['closed'] }}"/>@endif
                        @endforeach
                    @else
                        <polyline class="rp-l-created" points="{{ $chart['line_created'] }}"/>
                        <polyline class="rp-l-closed" points="{{ $chart['line_closed'] }}"/>
                        @foreach ($chart['days'] as $d)
                            <g class="rp-dotg" data-i="{{ $d['i'] }}">
                                <circle class="rp-dot rp-c-created" cx="{{ $d['cx'] }}" cy="{{ $d['y_created'] }}" r="4.5"/>
                                <circle class="rp-dot rp-c-closed" cx="{{ $d['cx'] }}" cy="{{ $d['y_closed'] }}" r="4.5"/>
                            </g>
                        @endforeach
                    @endif
                    <line class="rp-axis" x1="{{ $chart['left'] }}" x2="{{ $chart['right'] }}" y1="{{ $chart['base'] }}" y2="{{ $chart['base'] }}"/>
                    @foreach ($chart['labels'] as $l)
                        <text class="rp-tick" x="{{ $l['x'] }}" y="{{ $chart['base'] + 20 }}" text-anchor="middle">{{ $l['text'] }}</text>
                    @endforeach
                    @foreach ($chart['days'] as $d)
                        <rect class="rp-hit" data-i="{{ $d['i'] }}" data-label="{{ $d['long'] }}" data-created="{{ $d['created'] }}" data-closed="{{ $d['closed'] }}"
                              x="{{ $d['x0'] }}" y="0" width="{{ $d['w'] }}" height="{{ $chart['base'] }}"/>
                    @endforeach
                </g>
            </svg>
            <div class="rp-tip" id="rp-tip" hidden>
                <div class="rp-tip-date" id="rp-tip-date"></div>
                <div class="rp-tip-row"><span class="rp-key rp-key-created" aria-hidden="true"></span>{{ __('Created') }} <b id="rp-tip-created"></b></div>
                <div class="rp-tip-row"><span class="rp-key rp-key-closed" aria-hidden="true"></span>{{ __('Closed') }} <b id="rp-tip-closed"></b></div>
            </div>
            <div class="sr-only" id="rp-live" aria-live="polite"></div>
        </div>
        <p class="rp-chart-help">{{ __('Point at a day, or click the chart and use the arrow keys, to see its exact numbers.') }}</p>
    @endif

    <div class="rp-mt">
        <button type="button" class="btn btn-link rp-toggle" id="rp-table-toggle" aria-expanded="false" aria-controls="rp-day-table-wrap">
            <i class="glyphicon glyphicon-chevron-right" aria-hidden="true"></i>{{ __('Show the numbers for each day') }}
        </button>
        <div class="rp-table-wrap" id="rp-day-table-wrap" hidden>
            <table class="rp-table rp-day-table">
                <caption class="sr-only">{{ __('Conversations created and closed per day, newest first') }}</caption>
                <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col" class="rp-n">{{ __('Created') }}</th><th scope="col" class="rp-n">{{ __('Closed') }}</th></tr></thead>
                <tbody>
                @foreach (array_reverse($data['days']) as $d)
                    @php $c = \Carbon\Carbon::parse($d['date']); @endphp
                    <tr class="{{ $c->isWeekend() ? 'rp-weekend' : '' }}"><td>{{ $c->format('D, M j, Y') }}</td><td class="rp-n">{{ $d['created'] }}</td><td class="rp-n">{{ $d['closed'] }}</td></tr>
                @endforeach
                </tbody>
                <tfoot><tr><th scope="row">{{ __('Total') }}</th><th class="rp-n">{{ number_format($data['total_created']) }}</th><th class="rp-n">{{ number_format($data['total_closed']) }}</th></tr></tfoot>
            </table>
        </div>
    </div>
</section>
<p class="rp-foot">{{ __('Created counts conversations started on that day. Closed counts conversations closed on that day that are still closed now; a conversation reopened since is not counted.') }}</p>

<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    var toggle = document.getElementById('rp-table-toggle');
    var wrapT = document.getElementById('rp-day-table-wrap');
    if (toggle && wrapT) {
        toggle.addEventListener('click', function () {
            var open = toggle.getAttribute('aria-expanded') === 'true';
            toggle.setAttribute('aria-expanded', open ? 'false' : 'true');
            wrapT.hidden = open;
        });
    }
    var svg = document.getElementById('rp-chart');
    var wrap = document.getElementById('rp-chart-wrap');
    var tip = document.getElementById('rp-tip');
    if (!svg || !wrap || !tip) { return; }
    var hits = svg.querySelectorAll('.rp-hit');
    var live = document.getElementById('rp-live');
    var current = -1;
    function mark(i) {
        Array.prototype.forEach.call(svg.querySelectorAll('[data-i].is-active'), function (el) { el.classList.remove('is-active'); });
        if (i < 0) { return; }
        Array.prototype.forEach.call(svg.querySelectorAll('[data-i="' + i + '"]'), function (el) { el.classList.add('is-active'); });
    }
    function show(i, announce) {
        if (i < 0 || i >= hits.length) { return; }
        current = i;
        var h = hits[i];
        document.getElementById('rp-tip-date').textContent = h.getAttribute('data-label');
        document.getElementById('rp-tip-created').textContent = h.getAttribute('data-created');
        document.getElementById('rp-tip-closed').textContent = h.getAttribute('data-closed');
        mark(i);
        tip.hidden = false;
        var box = h.getBoundingClientRect();
        var outer = wrap.getBoundingClientRect();
        var x = box.left - outer.left + box.width / 2 + 14;
        if (x + tip.offsetWidth > outer.width) { x = box.left - outer.left + box.width / 2 - tip.offsetWidth - 14; }
        tip.style.transform = 'translate(' + Math.max(0, Math.round(x)) + 'px, 8px)';
        if (announce && live) {
            live.textContent = h.getAttribute('data-label') + ': ' + h.getAttribute('data-created') + ' ' + {!! json_encode(__('created'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!} + ', ' + h.getAttribute('data-closed') + ' ' + {!! json_encode(__('closed'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!} + '.';
        }
    }
    function hide() { tip.hidden = true; mark(-1); }
    Array.prototype.forEach.call(hits, function (h, i) {
        h.addEventListener('mouseenter', function () { show(i, false); });
    });
    svg.addEventListener('mouseleave', function () { if (document.activeElement !== svg) { hide(); } });
    svg.addEventListener('focus', function () { show(current < 0 ? hits.length - 1 : current, true); });
    svg.addEventListener('blur', hide);
    svg.addEventListener('keydown', function (e) {
        var next = null;
        if (e.key === 'ArrowRight') { next = Math.min(hits.length - 1, current + 1); }
        else if (e.key === 'ArrowLeft') { next = Math.max(0, current - 1); }
        else if (e.key === 'Home') { next = 0; }
        else if (e.key === 'End') { next = hits.length - 1; }
        else if (e.key === 'Escape') { hide(); return; }
        if (next !== null) { e.preventDefault(); show(next, true); }
    });
})();
</script>
