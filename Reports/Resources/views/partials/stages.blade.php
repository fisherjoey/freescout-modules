{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@if (!empty($data['unavailable']) || !empty($data['missing']))
    @include('reports::partials.file_needs')
@else
    @php
        $fmtDays = function ($d) { return $d === null ? null : \Modules\Reports\Services\FileCharts::num($d); };
        $daysWord = function ($d) use ($fmtDays) { return $d == 1 ? __('1 day') : __(':n days', ['n' => $fmtDays($d)]); };
        $slow = null;
        foreach ($data['stages'] as $s) {
            if ($s['stage_id'] === $data['slowest']) { $slow = $s; }
        }
        $chart = \Modules\Reports\Services\FileCharts::stages($data['stages'], $data['slowest']);
        $done = $data['completed'];
    @endphp

    <ul class="rp-tiles rp-mt" aria-label="{{ __('Summary for this period') }}">
        <li class="rp-tile">
            <span class="rp-tile-label">{{ __('Slowest stage') }}</span>
            @if ($slow)
                <span class="rp-tile-value rp-tile-text" title="{{ $slow['stage'] }}">{{ $slow['stage'] }}</span>
                <span class="rp-tile-note">{{ __('half of its visits took :d or more', ['d' => $daysWord($slow['median_days'])]) }}</span>
            @else
                <span class="rp-tile-value rp-tile-none">{{ __('Not known yet') }}</span>
                <span class="rp-tile-note">{{ __('no file finished a stage it entered in this period') }}</span>
            @endif
        </li>
        <li class="rp-tile">
            <span class="rp-tile-label">{{ __('Files completed') }}</span>
            <span class="rp-tile-value">{{ number_format($done['files']) }}</span>
            <span class="rp-tile-note">
                @if ($done['median_days'] !== null)
                    {{ __('median :d from the first stage to the end', ['d' => $daysWord($done['median_days'])]) }}
                @elseif (!$data['has_final'])
                    {{ __('no stage is marked as final, so nothing counts as completed') }}
                @else
                    {{ __('no file reached a final stage in this period') }}
                @endif
            </span>
        </li>
        <li class="rp-tile">
            <span class="rp-tile-label">{{ __('Stage visits finished') }}</span>
            <span class="rp-tile-value">{{ number_format($data['finished']) }}</span>
            <span class="rp-tile-note">{{ __('started in this period and moved on since') }}</span>
        </li>
        <li class="rp-tile">
            <span class="rp-tile-label">{{ __('Still waiting in a stage') }}</span>
            <span class="rp-tile-value">{{ number_format($data['open']) }}</span>
            <span class="rp-tile-note">
                @if ($data['open_avg_days'] !== null)
                    {{ __('there for :d on average so far', ['d' => $daysWord($data['open_avg_days'])]) }}
                @else
                    {{ __('started in this period and not moved on yet') }}
                @endif
            </span>
        </li>
    </ul>

    <section class="rp-card" aria-labelledby="rp-st-title">
        <div class="rp-card-head">
            <h3 class="rp-card-title" id="rp-st-title">{{ __('Days spent in each stage') }}</h3>
            <ul class="rp-legend" aria-label="{{ __('Legend') }}">
                <li><span class="rp-key rp-key-created" aria-hidden="true"></span>{{ __('Median (half took less)') }}</li>
                <li><svg class="rp-key-whisker" viewBox="0 0 16 12" aria-hidden="true" focusable="false"><line x1="1" y1="6" x2="14" y2="6"/><line x1="14" y1="1" x2="14" y2="11"/></svg>{{ __('90th percentile (nine in ten took less)') }}</li>
                <li><span class="rp-key rp-key-slow" aria-hidden="true"></span>{{ __('Slowest stage') }}</li>
            </ul>
        </div>
        @if ($data['history_empty'])
            <div class="rp-empty rp-mt">
                <i class="glyphicon glyphicon-time" aria-hidden="true"></i>
                <strong>{{ __('No stage history yet') }}</strong>
                {{ __('Client Files records each move from one stage to the next. Once files start moving, this report fills in.') }}
            </div>
        @elseif (!count($data['stages']))
            <div class="rp-empty rp-mt">
                <i class="glyphicon glyphicon-folder-open" aria-hidden="true"></i>
                <strong>{{ __('No stages yet') }}</strong>
                {{ __('Client Files has no stages set up.') }}
            </div>
        @elseif ($data['visits'] === 0)
            <div class="rp-empty rp-mt">
                <i class="glyphicon glyphicon-stats" aria-hidden="true"></i>
                <strong>{{ __('Nothing to chart') }}</strong>
                {{ __('No file entered a stage in this period. Try a longer period.') }}
            </div>
        @else
            @if ($chart['empty'])
                <p class="rp-card-note rp-mt">{{ __('No visit that started in this period has finished yet, so there are no times to compare. The table shows the files still waiting.') }}</p>
            @else
            <div class="rp-chart-wrap">
                <svg class="rp-chart rp-hchart" id="rp-stage-chart" viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" preserveAspectRatio="xMidYMid meet"
                     role="img" aria-labelledby="rp-stage-chart-title rp-stage-chart-desc">
                    <title id="rp-stage-chart-title">{{ __('Median and 90th percentile days spent in each stage') }}</title>
                    <desc id="rp-stage-chart-desc">
                        @if ($slow){{ __('The slowest stage is :stage, with a median of :d.', ['stage' => $slow['stage'], 'd' => $daysWord($slow['median_days'])]) }}@endif
                        @foreach ($data['stages'] as $s)
                            @if ($s['median_days'] !== null){{ __(':stage: median :m, 90th percentile :p.', ['stage' => $s['stage'], 'm' => $daysWord($s['median_days']), 'p' => $daysWord($s['p90_days'])]) }} @else{{ __(':stage: no finished visits.', ['stage' => $s['stage']]) }} @endif
                        @endforeach
                        {{ __('The same numbers are in the table below the chart.') }}
                    </desc>
                    <g aria-hidden="true">
                        @foreach ($chart['ticks'] as $t)
                            <line class="{{ $t['value'] == 0 ? 'rp-axis' : 'rp-grid' }}" x1="{{ $t['x'] }}" x2="{{ $t['x'] }}" y1="{{ $chart['top'] }}" y2="{{ $chart['base'] }}"/>
                            <text class="rp-tick" x="{{ $t['x'] }}" y="{{ $chart['base'] + 18 }}" text-anchor="middle">{{ $t['text'] }}</text>
                        @endforeach
                        <text class="rp-tick" x="{{ $chart['right'] + 10 }}" y="{{ $chart['base'] + 18 }}" text-anchor="start">{{ __('days') }}</text>
                        @foreach ($chart['rows'] as $r)
                            <g class="rp-srow {{ $r['slowest'] ? 'is-slowest' : '' }}">
                                <title>{{ $r['has'] ? __(':stage: median :m, 90th percentile :p', ['stage' => $r['stage'], 'm' => $daysWord($r['median']), 'p' => $daysWord($r['p90'])]) : __(':stage: no finished visits', ['stage' => $r['stage']]) }}</title>
                                <rect class="rp-srow-hit" x="0" y="{{ $r['y'] }}" width="{{ $chart['width'] }}" height="{{ $r['h'] }}"/>
                                <text class="rp-sname" x="{{ $chart['left'] - 12 }}" y="{{ $r['slowest'] ? $r['cy'] - 3 : $r['cy'] + 4 }}" text-anchor="end">{{ $r['short'] }}</text>
                                @if ($r['slowest'])
                                    <text class="rp-slow-label" x="{{ $chart['left'] - 12 }}" y="{{ $r['cy'] + 12 }}" text-anchor="end">{{ __('Slowest stage') }}</text>
                                @endif
                                @if ($r['has'])
                                    @if ($r['bar'])<path class="{{ $r['slowest'] ? 'rp-c-slow' : 'rp-c-created' }}" d="{{ $r['bar'] }}"/>@endif
                                    @if ($r['x_p90'] > $r['x_median'])
                                        <line class="rp-whisker" x1="{{ $r['x_median'] }}" x2="{{ $r['x_p90'] }}" y1="{{ $r['cy'] }}" y2="{{ $r['cy'] }}"/>
                                    @endif
                                    <line class="rp-whisker" x1="{{ $r['x_p90'] }}" x2="{{ $r['x_p90'] }}" y1="{{ $r['cy'] - 7 }}" y2="{{ $r['cy'] + 7 }}"/>
                                    <text class="rp-sval" x="{{ $r['x_text'] }}" y="{{ $r['cy'] + 4 }}"><tspan class="rp-sval-b">{{ $daysWord($r['median']) }}</tspan> {{ __('median, :p at 90th', ['p' => $fmtDays($r['p90'])]) }}</text>
                                @else
                                    <text class="rp-sval rp-sval-none" x="{{ $chart['left'] + 6 }}" y="{{ $r['cy'] + 4 }}">{{ __('No finished visits') }}</text>
                                @endif
                            </g>
                        @endforeach
                    </g>
                </svg>
            </div>
            <p class="rp-chart-help">{{ __('Point at a stage to see its numbers. Final stages are left out: a file stays there once it is done.') }}</p>
            @endif

            <table class="rp-table rp-mt">
                <caption class="sr-only">{{ __('Days spent in each stage, in board order') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ __('Stage') }}</th>
                        <th scope="col" class="rp-n">{{ __('Finished visits') }}</th>
                        <th scope="col" class="rp-n">{{ __('Median days') }}</th>
                        <th scope="col" class="rp-n">{{ __('90th percentile days') }}</th>
                        <th scope="col" class="rp-n">{{ __('Still in stage') }}</th>
                        <th scope="col" class="rp-n">{{ __('Average days so far') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($data['stages'] as $s)
                    <tr>
                        <th scope="row" class="rp-rowhead">{{ $s['stage'] }}
                            @if ($s['stage_id'] === $data['slowest'])
                                <span class="rp-chip rp-chip-slow"><i class="glyphicon glyphicon-hourglass" aria-hidden="true"></i>{{ __('Slowest') }}</span>
                            @endif
                        </th>
                        <td class="rp-n">{{ number_format($s['visits']) }}</td>
                        <td class="rp-n">@if ($s['median_days'] === null)<span class="rp-muted" aria-label="{{ __('none finished') }}">-</span>@else{{ number_format($s['median_days'], 1) }}@endif</td>
                        <td class="rp-n">@if ($s['p90_days'] === null)<span class="rp-muted" aria-label="{{ __('none finished') }}">-</span>@else{{ number_format($s['p90_days'], 1) }}@endif</td>
                        <td class="rp-n">{{ number_format($s['open']) }}</td>
                        <td class="rp-n">@if ($s['open_avg_days'] === null)<span class="rp-muted" aria-label="{{ __('none waiting') }}">-</span>@else{{ number_format($s['open_avg_days'], 1) }}@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <p class="rp-foot">
        {{ __('Counts each visit to a stage that started in this period. A file that goes back to an earlier stage makes a new visit, and each visit counts.') }}
        {{ __('Median and 90th percentile use finished visits only; visits still open are counted under "Still in stage" with how long they have waited so far.') }}
        {{ __('Files completed: files that reached a final stage in this period, timed from their first stage. All times are calendar days.') }}
    </p>
@endif
