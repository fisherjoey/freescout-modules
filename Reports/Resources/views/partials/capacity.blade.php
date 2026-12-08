{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@if (!empty($data['unavailable']) || !empty($data['missing']))
    @include('reports::partials.file_needs')
@else
    @php
        $all = array_merge($data['rows'], [$data['unassigned']]);
        $maxOpen = max(1, max(array_merge([0], array_column($all, 'open'))));
        $maxDone = max(1, max(array_merge([0], array_filter(array_column($all, 'completed')))));
        $dash = '<span class="rp-muted" aria-label="' . e(__('not known')) . '">-</span>';
        $bar = function ($v, $max) { return $v > 0 ? max(3, round($v / $max * 70, 1)) : 0; };
        $one = function ($v) { return $v === null ? null : number_format($v, 1); };
        $t = $data['totals'];
        $peak = $data['peak'];
        $chart = \Modules\Reports\Services\FileCharts::weeks($peak['weeks']);
        $stageName = $peak['stage'] ? $peak['stage']['name'] : '';
        $filesText = function ($n) { return $n === 1 ? __('1 file') : __(':n files', ['n' => number_format($n)]); };
    @endphp

    @if (!$data['has_history_owner'])
        <div class="rp-callout rp-callout-warn" role="status">
            <i class="glyphicon glyphicon-exclamation-sign" aria-hidden="true"></i>
            <span>{{ __('The column cf_stage_history.owner_user_id is missing, so this report cannot tell who handled each stage. The Completed, Stages finished and Median days per stage columns are left empty. The other columns are not affected.') }}</span>
        </div>
    @endif
    @if (!$data['has_stage_changed'])
        <div class="rp-callout rp-callout-info">
            <i class="glyphicon glyphicon-info-sign" aria-hidden="true"></i>
            <span>{{ __('The column cf_files.stage_changed_at is missing, so days in the current stage are counted from when each file was created.') }}</span>
        </div>
    @endif

    <ul class="rp-tiles rp-mt" aria-label="{{ __('Summary') }}">
        <li class="rp-tile">
            <span class="rp-tile-label">{{ __('Open files now') }}</span>
            <span class="rp-tile-value">{{ number_format($t['open']) }}</span>
            <span class="rp-tile-note">{{ __(':n of them unassigned', ['n' => number_format($data['unassigned']['open'])]) }}</span>
        </li>
        <li class="rp-tile">
            <span class="rp-tile-label">{{ __('Late now') }}</span>
            <span class="rp-tile-value">{{ number_format($t['late']) }}</span>
            <span class="rp-tile-note">{{ __('open files past their due date') }}</span>
        </li>
        <li class="rp-tile">
            <span class="rp-tile-label">{{ __('Due within 7 days') }}</span>
            <span class="rp-tile-value">{{ number_format($t['due_soon']) }}</span>
            <span class="rp-tile-note">{{ __('due today or in the next 7 days') }}</span>
        </li>
        <li class="rp-tile">
            <span class="rp-tile-label">{{ __('Completed in this period') }}</span>
            <span class="rp-tile-value">{{ number_format($t['completed']) }}</span>
            <span class="rp-tile-note">{{ __('files that reached a final stage') }}</span>
        </li>
    </ul>

    <section class="rp-card" aria-labelledby="rp-cap-title">
        <div class="rp-card-head">
            <h3 class="rp-card-title" id="rp-cap-title">{{ __('Who is carrying what') }}</h3>
            <p class="rp-card-note">{{ __('Open, late and due soon are right now. Completed and stages finished are for the period.') }}</p>
        </div>
        @if ($data['history_empty'])
            <div class="rp-callout rp-callout-info rp-callout-tight">
                <i class="glyphicon glyphicon-info-sign" aria-hidden="true"></i>
                <span>{{ __('There is no stage history yet, so the period columns are all zero. They fill in once files start moving between stages.') }}</span>
            </div>
        @endif
        <div class="rp-scroll">
        <table class="rp-table rp-cap">
            <thead>
                <tr>
                    <th scope="col">{{ __('Person') }}</th>
                    <th scope="col" class="rp-cap-bar">{{ __('Open files') }}</th>
                    <th scope="col" class="rp-n">{{ __('Late') }}</th>
                    <th scope="col" class="rp-n">{{ __('Due within 7 days') }}</th>
                    <th scope="col" class="rp-n">{{ __('Average days in current stage') }}</th>
                    <th scope="col" class="rp-cap-bar">{{ __('Completed') }}</th>
                    <th scope="col" class="rp-n">{{ __('Stages finished') }}</th>
                    <th scope="col" class="rp-n">{{ __('Median days per stage') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($all as $r)
                <tr class="{{ $r['user_id'] === null ? 'rp-unassigned' : '' }}">
                    <th scope="row" class="rp-rowhead">
                        @if ($r['user_id'] === null)
                            <span class="rp-chip rp-chip-ghost">{{ $r['name'] }}</span>
                        @else
                            {{ $r['name'] }} @if ($r['email'] !== '')<span class="rp-sub">{{ $r['email'] }}</span>@endif
                        @endif
                    </th>
                    <td><span class="rp-bar-cell">@if ($r['open'] > 0)<span class="rp-bar" style="width:{{ $bar($r['open'], $maxOpen) }}%" aria-hidden="true"></span>@endif<span class="rp-bar-num {{ $r['open'] ? '' : 'rp-bar-zero' }}">{{ number_format($r['open']) }}</span></span></td>
                    <td class="rp-n">
                        @if ($r['late'] > 0)
                            <span class="rp-chip rp-chip-danger"><i class="glyphicon glyphicon-warning-sign" aria-hidden="true"></i>{{ __(':n late', ['n' => number_format($r['late'])]) }}</span>
                        @else
                            <span class="rp-bar-zero">0</span>
                        @endif
                    </td>
                    <td class="rp-n">
                        @if ($r['due_soon'] > 0)
                            <span class="rp-chip rp-chip-warn">{{ __(':n due soon', ['n' => number_format($r['due_soon'])]) }}</span>
                        @else
                            <span class="rp-bar-zero">0</span>
                        @endif
                    </td>
                    <td class="rp-n">@if ($r['avg_stage_days'] === null)<span class="rp-muted" aria-label="{{ __('no open files') }}">-</span>@else{{ $one($r['avg_stage_days']) }}@endif</td>
                    <td>@if ($r['completed'] === null){!! $dash !!}@else<span class="rp-bar-cell">@if ($r['completed'] > 0)<span class="rp-bar rp-bar-done" style="width:{{ $bar($r['completed'], $maxDone) }}%" aria-hidden="true"></span>@endif<span class="rp-bar-num {{ $r['completed'] ? '' : 'rp-bar-zero' }}">{{ number_format($r['completed']) }}</span></span>@endif</td>
                    <td class="rp-n">@if ($r['stages_done'] === null){!! $dash !!}@else{{ number_format($r['stages_done']) }}@endif</td>
                    <td class="rp-n">@if ($r['median_stage_days'] === null)<span class="rp-muted" aria-label="{{ __('none finished') }}">-</span>@else{{ $one($r['median_stage_days']) }}@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </section>

    <section class="rp-card" aria-labelledby="rp-peak-title">
        <div class="rp-card-head">
            <h3 class="rp-card-title" id="rp-peak-title">{{ __('Peak weeks: files entering :stage', ['stage' => $stageName]) }}</h3>
            @include('reports::partials.csv_link', ['csvLabel' => __('Download weeks (CSV)'), 'csvExtra' => array_filter(['part' => 'weeks', 'stage' => $peak['stage'] ? $peak['stage']['id'] : null])])
        </div>
        <p class="rp-card-note">
            @if (!$peak['stage'])
                {{ __('Client Files has no stages set up.') }}
            @elseif ($peak['peak'] && $peak['peak_weeks'] > 1)
                {{ __(':n entered :stage in this period. :k weeks tied as the busiest, with :w each; the first started :day.', ['n' => $filesText($peak['total']), 'stage' => $stageName, 'k' => $peak['peak_weeks'], 'w' => $filesText($peak['peak']['files']), 'day' => $peak['peak']['long']]) }}
            @elseif ($peak['peak'])
                {{ __(':n entered :stage in this period. The busiest week started :day, with :w.', ['n' => $filesText($peak['total']), 'stage' => $stageName, 'day' => $peak['peak']['long'], 'w' => $filesText($peak['peak']['files'])]) }}
            @endif
        </p>
        @if ($chart['empty'])
            <div class="rp-empty rp-mt">
                <i class="glyphicon glyphicon-stats" aria-hidden="true"></i>
                <strong>{{ __('Nothing to chart') }}</strong>
                {{ __('No file entered this stage in the period. Try a longer period or another stage.') }}
            </div>
        @else
            <div class="rp-chart-wrap">
                <svg class="rp-chart rp-wchart" viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" preserveAspectRatio="xMidYMid meet"
                     role="img" aria-labelledby="rp-peak-chart-title rp-peak-chart-desc">
                    <title id="rp-peak-chart-title">{{ __('Files entering :stage each week', ['stage' => $stageName]) }}</title>
                    <desc id="rp-peak-chart-desc">@foreach ($chart['weeks'] as $w){{ __('Week of :day: :n.', ['day' => $w['label'], 'n' => $w['files']]) }} @endforeach</desc>
                    <g aria-hidden="true">
                        @foreach ($chart['ticks'] as $tk)
                            <line class="{{ $tk['value'] === 0 ? 'rp-axis' : 'rp-grid' }}" x1="{{ $chart['left'] }}" x2="{{ $chart['right'] }}" y1="{{ $tk['y'] }}" y2="{{ $tk['y'] }}"/>
                            <text class="rp-tick" x="{{ $chart['left'] - 8 }}" y="{{ $tk['y'] + 4 }}" text-anchor="end">{{ number_format($tk['value']) }}</text>
                        @endforeach
                        @foreach ($chart['weeks'] as $w)
                            <g class="rp-wcol">
                                <title>{{ __('Week starting :day: :n', ['day' => $w['long'], 'n' => $filesText($w['files'])]) }}</title>
                                <rect class="rp-hit-show" x="{{ $w['x0'] }}" y="0" width="{{ $w['w'] }}" height="{{ $chart['base'] }}"/>
                                @if ($w['bar'])<path class="{{ $w['peak'] ? 'rp-c-slow' : 'rp-c-created' }}" d="{{ $w['bar'] }}"/>@endif
                                @if ($w['peak'])
                                    <text class="rp-peak-label" x="{{ $w['cx'] }}" y="{{ $w['y'] - 6 }}" text-anchor="middle">{{ __('Peak: :n', ['n' => $w['files']]) }}</text>
                                @endif
                                @if ($w['show_label'])
                                    <text class="rp-tick" x="{{ $w['cx'] }}" y="{{ $chart['base'] + 18 }}" text-anchor="middle">{{ $w['label'] }}</text>
                                @endif
                            </g>
                        @endforeach
                    </g>
                </svg>
            </div>
            <p class="rp-chart-help">{{ __('Each column is a week starting on Monday; the first and last weeks may be cut short by the period. Point at a column to see its number.') }}</p>
        @endif
    </section>
    <p class="rp-foot">
        {{ __('Open files: files not closed and not in a final stage, by their owner now. Late: the due date has passed. Due within 7 days: due today or in the next 7 days.') }}
        {{ __('Completed: files that reached a final stage in this period, credited to whoever owned the file when it left its previous stage.') }}
        {{ __('Stages finished: stage visits that ended in this period, credited to whoever owned the file at that moment; the median is the middle length of those visits.') }}
    </p>
@endif
